<?php

declare(strict_types=1);

namespace Storely\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Storely\DriverFactory;
use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;
use Storely\Events\SpaceChecked;
use Storely\Exceptions\StorelyException;
use Storely\Models\StorelySpace;

/**
 * Space registry. Credentials are encrypted at rest and never returned. A space serves
 * files only after a live check passes on its current credentials.
 */
class SpaceService
{
    public function __construct(private readonly DriverFactory $drivers) {}

    /** @param  array<string, string|null>  $credentials */
    public function create(string $name, SpaceDriver $driver, array $credentials, int $priority = 100, ?int $capacityBytes = null): StorelySpace
    {
        $space = new StorelySpace(['name' => $this->cleanName($name)]);
        $space->driver = $driver;
        $space->status = SpaceStatus::Disabled;
        $space->priority = $this->cleanPriority($priority);
        $space->capacity_bytes = $this->cleanCapacity($capacityBytes);
        $space->credentials = $this->cleanCredentials($driver, $credentials, []);

        $this->validateMirror(null, $space->mirror_space_id);
        $space->save();

        return $space;
    }

    /**
     * Blank values keep the stored secret. Any real change disables the space and clears its check.
     *
     * @param  array<string, string|null>  $credentials
     */
    public function update(StorelySpace $space, string $name, array $credentials): StorelySpace
    {
        $space->name = $this->cleanName($name);
        $merged = $this->cleanCredentials($space->driver, $credentials, $space->credentials);

        return DB::transaction(function () use ($space, $merged): StorelySpace {
            $fresh = StorelySpace::lockForUpdate()->findOrFail($space->id);
            $changed = $merged !== $fresh->credentials;
            $fresh->name = $space->name;
            $fresh->credentials = $merged;
            if ($changed) {
                $fresh->status = SpaceStatus::Disabled;
                $fresh->last_check_ok = false;
                $fresh->checked_config_hash = null;
                $fresh->last_check_message = null;
            }
            $fresh->save();

            return $fresh;
        });
    }

    /** Runs the live check and records the result against the exact credentials checked. */
    public function check(StorelySpace $space): StorelySpace
    {
        try {
            $message = $this->drivers->make($space)->test();
            $ok = true;
        } catch (StorelyException $e) {
            $message = $e->getMessage();
            $ok = false;
        }

        $space->last_checked_at = now();
        $space->last_check_ok = $ok;
        $space->checked_config_hash = $ok ? $space->configHash() : null;
        $space->last_check_message = mb_substr($message, 0, 250);
        if (! $ok && $space->status->needsPassingCheck()) {
            $space->status = SpaceStatus::Disabled;
        }
        $space->save();

        SpaceChecked::dispatch($space, $ok, $space->last_check_message ?? '');

        return $space;
    }

    public function setStatus(StorelySpace $space, SpaceStatus $status): StorelySpace
    {
        if ($status->needsPassingCheck() && ! $space->hasPassingCheck()) {
            throw ValidationException::withMessages(['status' => 'The live check must pass on the current credentials before the space can serve files.']);
        }

        $space->status = $status;
        $space->save();

        return $space;
    }

    public function setPriority(StorelySpace $space, int $priority): StorelySpace
    {
        $space->priority = $this->cleanPriority($priority);
        $space->save();

        return $space;
    }

    /** Capacity drives the usage meter and the capacity-warning event. Null means unknown. */
    public function setCapacity(StorelySpace $space, ?int $bytes): StorelySpace
    {
        $space->capacity_bytes = $this->cleanCapacity($bytes);
        $space->save();

        return $space;
    }

    public function setMirror(StorelySpace $space, ?StorelySpace $mirror): StorelySpace
    {
        $this->validateMirror($space, $mirror?->id);
        $space->mirror_space_id = $mirror?->id;
        $space->save();

        return $space;
    }

    /** @return array{files: int, bytes: int, percent: int|null, warning: bool} */
    public function usage(StorelySpace $space): array
    {
        $row = DB::table('storely_file_locations')
            ->join('storely_files', 'storely_files.id', '=', 'storely_file_locations.storely_file_id')
            ->where('storely_file_locations.storely_space_id', $space->id)
            ->whereNull('storely_file_locations.deleted_at')
            ->whereNull('storely_files.deleted_at')
            ->selectRaw('count(*) as n, coalesce(sum(storely_files.size), 0) as b')
            ->first();
        $bytes = (int) ($row->b ?? 0);
        $percent = $space->capacity_bytes ? (int) floor($bytes / $space->capacity_bytes * 100) : null;

        return [
            'files' => (int) ($row->n ?? 0),
            'bytes' => $bytes,
            'percent' => $percent,
            'warning' => $percent !== null && $percent >= $this->warningPercent(),
        ];
    }

    /**
     * Usage for every space, keyed by space id.
     *
     * @return array<int, array{files: int, bytes: int, percent: int|null, warning: bool}>
     */
    public function usageAll(): array
    {
        $out = [];
        foreach (StorelySpace::query()->orderBy('priority')->orderBy('id')->get() as $space) {
            $out[$space->id] = $this->usage($space);
        }

        return $out;
    }

    public function delete(StorelySpace $space): void
    {
        if ($space->status !== SpaceStatus::Disabled) {
            throw ValidationException::withMessages(['status' => 'Disable the space before deleting it.']);
        }
        if ($space->locations()->exists()) {
            throw ValidationException::withMessages(['space' => 'The space still hosts file copies. Drain it first.']);
        }

        $space->delete();
    }

    public function warningPercent(): int
    {
        return max(1, min(100, (int) config('storely.capacity_warning_percent', 80)));
    }

    private function validateMirror(?StorelySpace $space, ?int $mirrorId): void
    {
        if ($mirrorId !== null) {
            if ($space !== null && $mirrorId === $space->id) {
                throw ValidationException::withMessages(['mirror' => 'A space cannot mirror itself.']);
            }
            if (StorelySpace::find($mirrorId) === null) {
                throw ValidationException::withMessages(['mirror' => 'The mirror space does not exist.']);
            }
        }
    }

    private function cleanName(string $name): string
    {
        $name = trim($name);
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['name' => 'The space name must be between 2 and 100 characters.']);
        }

        return $name;
    }

    private function cleanPriority(int $priority): int
    {
        return max(1, min(65000, $priority));
    }

    private function cleanCapacity(?int $bytes): ?int
    {
        if ($bytes !== null && $bytes < 1) {
            throw ValidationException::withMessages(['capacity' => 'The capacity must be greater than zero.']);
        }

        return $bytes;
    }

    /**
     * @param  array<string, string|null>  $input
     * @param  array<string, string>  $existing
     * @return array<string, string>
     */
    private function cleanCredentials(SpaceDriver $driver, array $input, array $existing): array
    {
        $out = [];
        $errors = [];
        foreach ($driver->fields() as $field => $spec) {
            $value = isset($input[$field]) ? trim((string) $input[$field]) : '';
            if ($value === '') {
                $value = (string) ($existing[$field] ?? '');
            }
            if ($value === '' && $spec['required']) {
                $errors["credentials.$field"] = 'The field "'.$spec['label'].'" is required.';
            }
            if (mb_strlen($value) > 1000) {
                $errors["credentials.$field"] = 'The value is too long.';
            }
            if ($value !== '') {
                $out[$field] = $value;
            }
        }

        $this->validateShapes($driver, $out, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $credentials
     * @param  array<string, string>  $errors
     */
    private function validateShapes(SpaceDriver $driver, array $credentials, array &$errors): void
    {
        foreach (['endpoint', 'proxy_base_url'] as $urlField) {
            if (! isset($credentials[$urlField])) {
                continue;
            }
            if (! preg_match('#^https://([A-Za-z0-9-]+\.)+[A-Za-z]{2,}(:\d+)?(/.*)?$#', $credentials[$urlField])) {
                $errors["credentials.$urlField"] = 'The URL must start with https:// and use a domain name (not an IP).';
            }
        }
        if ($driver === SpaceDriver::R2 && isset($credentials['account_id']) && ! preg_match('/^[A-Fa-f0-9]{32}$/', $credentials['account_id'])) {
            $errors['credentials.account_id'] = 'The Account ID must be 32 hexadecimal characters.';
        }
        if ($driver === SpaceDriver::Local && isset($credentials['root']) && ! preg_match('/^[A-Za-z0-9_-]{1,40}$/', $credentials['root'])) {
            $errors['credentials.root'] = 'The directory name may only contain letters, numbers, dashes and underscores.';
        }
    }
}

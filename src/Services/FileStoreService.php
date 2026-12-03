<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Illuminate\Support\Facades\DB;
use Makhzan\Contracts\StorageDriver;
use Makhzan\Contracts\SupportsTemporaryUrls;
use Makhzan\DriverFactory;
use Makhzan\Enums\LocationRole;
use Makhzan\Enums\SpaceStatus;
use Makhzan\Events\FileStored;
use Makhzan\Events\SpaceCapacityWarning;
use Makhzan\Events\SpaceFailover;
use Makhzan\Exceptions\AllSpacesFailedException;
use Makhzan\Exceptions\MakhzanException;
use Makhzan\Exceptions\NoUsableSpaceException;
use Makhzan\Jobs\MirrorFileJob;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanSpace;
use Throwable;

/**
 * Content-addressed file store over the space drivers: SHA-256 dedup, several locations
 * per file, automatic failover on writes and reads, verified copies. Callers authorize
 * the user action; this class does not know about permissions.
 */
class FileStoreService
{
    public function __construct(
        private readonly DriverFactory $drivers,
        private readonly SpaceResolver $resolver,
        private readonly SpaceService $spaces,
    ) {}

    /**
     * Stores the bytes once, on the first writable space in fill order; on failure it
     * fails over to the next candidate. Identical content (same SHA-256 and size)
     * returns the existing file.
     *
     * @param  resource  $stream
     *
     * @throws NoUsableSpaceException when no space can accept the file
     * @throws AllSpacesFailedException when every candidate rejected the write
     */
    public function store($stream, string $name, ?string $mime = null, string $category = 'general'): MakhzanFile
    {
        [$path, $sha, $size] = $this->spool($stream);

        try {
            if ($existing = $this->findLive($sha, $size)) {
                $location = $existing->locations()->orderBy('id')->first();
                if ($location !== null) {
                    FileStored::dispatch($existing, $location, true);
                }

                return $existing;
            }

            $candidates = $this->resolver->candidates($size, $category);
            if ($candidates === []) {
                throw new NoUsableSpaceException('No active storage space with a passing check can accept this file.');
            }

            $failures = [];
            foreach ($candidates as $index => $candidate) {
                $space = $candidate['space'];
                $driver = $this->drivers->make($space);
                $key = $this->keyFor($sha);
                $handle = fopen($path, 'rb');
                if ($handle === false) {
                    throw new MakhzanException('Could not re-open the spooled upload.');
                }
                try {
                    $locator = $driver->put($key, $handle, $mime);
                } catch (MakhzanException $e) {
                    $failures[$space->id] = $e->getMessage();
                    $next = $candidates[$index + 1]['space'] ?? null;
                    if ($next !== null) {
                        SpaceFailover::dispatch($space, $next, $e->getMessage());
                    }

                    continue;
                } finally {
                    fclose($handle);
                }

                try {
                    $stored = $this->record($sha, $size, $name, $mime, $space, $driver, $locator);
                } catch (Throwable $e) {
                    $this->quietDelete($driver, $locator);
                    throw $e;
                }

                $this->afterStore($space, $stored, $size, $candidate['mirror']);

                return $stored;
            }

            throw new AllSpacesFailedException($failures);
        } finally {
            @unlink($path);
        }
    }

    /**
     * Opens the file, trying the primary location first and then the mirrors.
     *
     * @return array{stream: resource, space: MakhzanSpace}
     */
    public function read(MakhzanFile $file, ?int $excludeSpaceId = null): array
    {
        $locations = $file->locations()->with('space')->get()
            ->filter(fn (MakhzanFileLocation $l) => $l->space !== null && $l->space->status !== SpaceStatus::Disabled && $l->makhzan_space_id !== $excludeSpaceId)
            ->sortBy(fn (MakhzanFileLocation $l) => $l->role === LocationRole::Primary ? 0 : 1);

        foreach ($locations as $location) {
            /** @var MakhzanSpace $space */
            $space = $location->space;
            try {
                return ['stream' => $this->drivers->make($space)->read($location->locator), 'space' => $space];
            } catch (MakhzanException) {
                continue; // failover to the next copy
            }
        }

        throw new MakhzanException('No copy of the file is currently available.');
    }

    /**
     * Copies the file to another space and verifies the copy by SHA-256. Idempotent.
     */
    public function copyTo(MakhzanFile $file, MakhzanSpace $target, LocationRole $role = LocationRole::Mirror): MakhzanFileLocation
    {
        if ($existing = MakhzanFileLocation::query()->where('makhzan_file_id', $file->id)->where('makhzan_space_id', $target->id)->first()) {
            return $existing;
        }
        if (! $target->status->acceptsWrites()) {
            throw new MakhzanException('The target space does not accept writes.');
        }
        if (($max = $target->driver->maxFileBytes()) !== null && $file->size > $max) {
            throw new MakhzanException('The file is larger than this space\'s per-file limit.');
        }

        $source = $this->read($file, $target->id)['stream'];
        $driver = $this->drivers->make($target);
        $locator = $driver->put($this->keyFor($file->sha256), $source, $file->mime);
        fclose($source);

        try {
            [$sha, $size] = $this->hashStream($driver->read($locator));
            if ($sha !== $file->sha256 || $size !== $file->size) {
                throw new MakhzanException('SHA-256 verification of the new copy failed.');
            }

            return DB::transaction(function () use ($file, $target, $locator, $role): MakhzanFileLocation {
                $dup = MakhzanFileLocation::query()->where('makhzan_file_id', $file->id)->where('makhzan_space_id', $target->id)->lockForUpdate()->first();

                return $dup ?? $this->addLocation($file, $target, $locator, $role);
            });
        } catch (Throwable $e) {
            $this->quietDelete($driver, $locator);
            throw $e;
        }
    }

    /**
     * Moves one location to another space. The old copy is deleted only after the new one is verified.
     */
    public function move(MakhzanFileLocation $from, MakhzanSpace $to): void
    {
        if ($from->makhzan_space_id === $to->id) {
            return;
        }
        /** @var MakhzanFile $file */
        $file = $from->file;

        $new = $this->copyTo($file, $to, $from->role);
        if ($new->role !== $from->role && $from->role === LocationRole::Primary) {
            $new->forceFill(['role' => LocationRole::Primary])->save();
        }

        /** @var MakhzanSpace $fromSpace */
        $fromSpace = $from->space;
        $this->drivers->make($fromSpace)->delete($from->locator);
        $from->delete();
    }

    /** Removes one copy. The last copy of a live file cannot be removed this way. */
    public function removeLocation(MakhzanFileLocation $location): void
    {
        /** @var MakhzanFile $file */
        $file = $location->file;
        if ($file->locations()->count() <= 1) {
            throw new MakhzanException('This is the last copy of the file.');
        }
        /** @var MakhzanSpace $space */
        $space = $location->space;
        $this->drivers->make($space)->delete($location->locator);
        $wasPrimary = $location->role === LocationRole::Primary;
        $location->delete();

        if ($wasPrimary) {
            $file->locations()->orderBy('id')->first()?->forceFill(['role' => LocationRole::Primary])->save();
        }
    }

    private function record(string $sha, int $size, string $name, ?string $mime, MakhzanSpace $space, StorageDriver $driver, string $locator): MakhzanFile
    {
        return DB::transaction(function () use ($sha, $size, $name, $mime, $space, $driver, $locator): MakhzanFile {
            // Another upload of the same bytes may have won while we were uploading.
            $winner = MakhzanFile::query()->where('sha256', $sha)->where('size', $size)->lockForUpdate()->first();
            if ($winner !== null && $winner->locations()->exists()) {
                $this->quietDelete($driver, $locator);

                return $winner;
            }

            $file = $winner ?? new MakhzanFile;
            $file->fill(['original_name' => $this->cleanName($name), 'mime' => $mime]);
            $file->sha256 = $sha;
            $file->size = $size;
            $file->save();

            $this->addLocation($file, $space, $locator, LocationRole::Primary);

            return $file;
        });
    }

    private function afterStore(MakhzanSpace $space, MakhzanFile $stored, int $size, ?MakhzanSpace $mirror): void
    {
        if ($mirror !== null) {
            MirrorFileJob::dispatch($stored->id, $mirror->id)->afterCommit();
        }

        $location = $stored->locations()->where('makhzan_space_id', $space->id)->first();
        if ($location !== null) {
            FileStored::dispatch($stored, $location, false);
        }

        $this->warnIfCapacityCrossed($space, $size);
    }

    /** Fires SpaceCapacityWarning only when this write crossed the configured line. */
    private function warnIfCapacityCrossed(MakhzanSpace $space, int $justWritten): void
    {
        if ($space->capacity_bytes === null) {
            return;
        }
        $usage = $this->spaces->usage($space);
        $threshold = $this->spaces->warningPercent();
        $percent = $usage['percent'];
        if ($percent === null || $percent < $threshold) {
            return;
        }
        $beforePercent = (int) floor(($usage['bytes'] - $justWritten) / $space->capacity_bytes * 100);
        if ($beforePercent < $threshold) {
            SpaceCapacityWarning::dispatch($space, $usage['bytes'], $space->capacity_bytes, $percent);
        }
    }

    /**
     * A short-lived URL to one live copy, from the first space (in fill order)
     * whose driver can sign one. Null when no copy can produce a URL.
     */
    public function temporaryUrl(MakhzanFile $file, int $minutes = 5): ?string
    {
        $expiresAt = now()->addMinutes(max(1, min(10080, $minutes)));
        $locations = $file->locations()->with('space')->get()
            ->sortBy(fn (MakhzanFileLocation $l) => $l->space instanceof MakhzanSpace ? $l->space->priority : PHP_INT_MAX);
        foreach ($locations as $location) {
            /** @var MakhzanSpace|null $space */
            $space = $location->space;
            if ($space === null) {
                continue;
            }
            $driver = $this->drivers->make($space);
            if (! $driver instanceof SupportsTemporaryUrls) {
                continue;
            }
            try {
                return $driver->temporaryUrl($location->locator, $expiresAt);
            } catch (MakhzanException) {
                continue; // this copy cannot sign; try the next one
            }
        }

        return null;
    }

    /**
     * Soft-deletes the file. Remote copies stay in place until forceDelete() or
     * the makhzan:prune command removes them.
     */
    public function delete(MakhzanFile $file): void
    {
        $file->delete();
    }

    /**
     * Undoes a soft delete. The remote copies were left in place by delete(), so
     * restoring only touches the record; it throws when every copy is already gone.
     */
    public function restore(MakhzanFile $file): MakhzanFile
    {
        if (! $file->trashed()) {
            return $file;
        }
        if ($file->locations()->count() === 0) {
            throw new MakhzanException('The file has no copies left to restore.');
        }
        $file->restore();

        return $file;
    }

    /**
     * Permanently removes the file: every remote copy is deleted (best effort),
     * then the database rows go.
     */
    public function forceDelete(MakhzanFile $file): void
    {
        foreach ($file->locations()->withTrashed()->with('space')->get() as $location) {
            /** @var MakhzanSpace|null $space */
            $space = $location->space;
            if ($space !== null) {
                $this->quietDelete($this->drivers->make($space), $location->locator);
            }
        }
        $file->locations()->withTrashed()->forceDelete();
        $file->forceDelete();
    }

    private function findLive(string $sha, int $size): ?MakhzanFile
    {
        $file = MakhzanFile::query()->where('sha256', $sha)->where('size', $size)->first();

        return $file && $file->locations()->exists() ? $file : null;
    }

    private function addLocation(MakhzanFile $file, MakhzanSpace $space, string $locator, LocationRole $role): MakhzanFileLocation
    {
        // The unique (file, space) row may exist soft-deleted from an earlier move: reuse it.
        $location = MakhzanFileLocation::withTrashed()->where('makhzan_file_id', $file->id)->where('makhzan_space_id', $space->id)->first();
        if ($location?->trashed()) {
            $location->restore();
        }
        $location ??= new MakhzanFileLocation;
        $location->makhzan_file_id = $file->id;
        $location->makhzan_space_id = $space->id;
        $location->locator = $locator;
        $location->role = $role;
        $location->verified_at = now();
        $location->save();

        return $location;
    }

    private function keyFor(string $sha): string
    {
        return 'files/'.substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha;
    }

    private function cleanName(string $name): string
    {
        $name = trim(basename(str_replace('\\', '/', $name)));

        return mb_substr($name === '' ? 'file' : $name, 0, 255);
    }

    private function quietDelete(StorageDriver $driver, string $locator): void
    {
        try {
            $driver->delete($locator);
        } catch (Throwable) {
            // Best effort cleanup; an orphan object is harmless and content-addressed.
        }
    }

    /**
     * @param  resource  $stream
     * @return array{0: string, 1: string, 2: int}
     */
    private function spool($stream): array
    {
        $path = tempnam(sys_get_temp_dir(), 'mkz');
        if ($path === false) {
            throw new MakhzanException('Could not create a temporary spool file.');
        }
        $out = fopen($path, 'wb');
        if ($out === false) {
            @unlink($path);
            throw new MakhzanException('Could not open the spool file.');
        }
        $ctx = hash_init('sha256');
        $size = 0;
        $max = (int) config('makhzan.max_upload_bytes');
        while (! feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $size += strlen($chunk);
            if ($size > $max) {
                fclose($out);
                @unlink($path);
                throw new MakhzanException('The file is larger than the allowed maximum.');
            }
            hash_update($ctx, $chunk);
            fwrite($out, $chunk);
        }
        fclose($out);
        if ($size === 0) {
            @unlink($path);
            throw new MakhzanException('The file is empty.');
        }

        return [$path, hash_final($ctx), $size];
    }

    /**
     * @param  resource  $stream
     * @return array{0: string, 1: int}
     */
    private function hashStream($stream): array
    {
        $ctx = hash_init('sha256');
        $size = 0;
        while (! feof($stream)) {
            $chunk = fread($stream, 1024 * 1024);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $size += strlen($chunk);
            hash_update($ctx, $chunk);
        }
        fclose($stream);

        return [hash_final($ctx), $size];
    }
}

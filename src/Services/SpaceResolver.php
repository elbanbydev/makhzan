<?php

declare(strict_types=1);

namespace Storely\Services;

use Storely\Enums\SpaceStatus;
use Storely\Exceptions\NoUsableSpaceException;
use Storely\Models\StorelyRoutingRule;
use Storely\Models\StorelySpace;

/**
 * Chooses the spaces a new file is written to. Active routing rules are evaluated
 * first (ascending priority, first match order); spaces no rule claims follow in
 * plain fill order. Every candidate is an active space with a passing check that
 * fits the file.
 */
class SpaceResolver
{
    /**
     * Ordered write candidates for a file, each with the mirror that applies.
     *
     * @return list<array{space: StorelySpace, mirror: StorelySpace|null}>
     */
    public function candidates(int $size, string $category = 'general'): array
    {
        $picked = [];
        $out = [];

        foreach (StorelyRoutingRule::query()->where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $rule) {
            if (! $rule->matches($size, $category)) {
                continue;
            }
            $space = $rule->space;
            if ($space === null || isset($picked[$space->id]) || ! $this->writable($space, $size)) {
                continue; // a broken rule falls through to the next one
            }
            $mirror = $rule->mirror;
            $out[] = ['space' => $space, 'mirror' => $mirror !== null && $this->writable($mirror, $size) ? $mirror : null];
            $picked[$space->id] = true;
        }

        foreach ($this->writableSpaces($size) as $space) {
            if (isset($picked[$space->id])) {
                continue;
            }
            $mirror = $space->mirror;
            $out[] = ['space' => $space, 'mirror' => $mirror !== null && $this->writable($mirror, $size) ? $mirror : null];
            $picked[$space->id] = true;
        }

        return $out;
    }

    /** The first candidate space, or a NoUsableSpaceException naming the reason. */
    public function resolve(int $size, string $category = 'general'): StorelySpace
    {
        $candidates = $this->candidates($size, $category);
        if ($candidates === []) {
            throw new NoUsableSpaceException('No active storage space with a passing check can accept this file.');
        }

        return $candidates[0]['space'];
    }

    /** @return list<StorelySpace> */
    private function writableSpaces(int $size): array
    {
        /** @var list<StorelySpace> */
        return StorelySpace::query()
            ->where('status', SpaceStatus::Active->value)
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(fn (StorelySpace $space) => $this->writable($space, $size))
            ->values()
            ->all();
    }

    public function writable(StorelySpace $space, int $size): bool
    {
        if (! $space->status->acceptsWrites() || ! $space->hasPassingCheck()) {
            return false;
        }
        $max = $space->driver->maxFileBytes();
        if ($max !== null && $size > $max) {
            return false;
        }

        return $this->fitsCapacity($space, $size);
    }

    /** True when the space's declared capacity can still hold the file. Unknown capacity always fits. */
    public function fitsCapacity(StorelySpace $space, int $size): bool
    {
        if ($space->capacity_bytes === null) {
            return true;
        }
        $used = (int) $space->locations()
            ->join('storely_files', 'storely_files.id', '=', 'storely_file_locations.storely_file_id')
            ->whereNull('storely_file_locations.deleted_at')
            ->whereNull('storely_files.deleted_at')
            ->sum('storely_files.size');

        return $used + $size <= $space->capacity_bytes;
    }
}

<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Makhzan\Enums\SpaceStatus;
use Makhzan\Exceptions\NoUsableSpaceException;
use Makhzan\Models\MakhzanRoutingRule;
use Makhzan\Models\MakhzanSpace;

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
     * @return list<array{space: MakhzanSpace, mirror: MakhzanSpace|null}>
     */
    public function candidates(int $size, string $category = 'general'): array
    {
        $picked = [];
        $out = [];

        foreach (MakhzanRoutingRule::query()->where('is_active', true)->orderBy('priority')->orderBy('id')->get() as $rule) {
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
    public function resolve(int $size, string $category = 'general'): MakhzanSpace
    {
        $candidates = $this->candidates($size, $category);
        if ($candidates === []) {
            throw new NoUsableSpaceException('No active storage space with a passing check can accept this file.');
        }

        return $candidates[0]['space'];
    }

    /** @return list<MakhzanSpace> */
    private function writableSpaces(int $size): array
    {
        /** @var list<MakhzanSpace> */
        return MakhzanSpace::query()
            ->where('status', SpaceStatus::Active->value)
            ->orderBy('priority')
            ->orderBy('id')
            ->get()
            ->filter(fn (MakhzanSpace $space) => $this->writable($space, $size))
            ->values()
            ->all();
    }

    public function writable(MakhzanSpace $space, int $size): bool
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
    public function fitsCapacity(MakhzanSpace $space, int $size): bool
    {
        if ($space->capacity_bytes === null) {
            return true;
        }
        $used = (int) $space->locations()
            ->join('makhzan_files', 'makhzan_files.id', '=', 'makhzan_file_locations.makhzan_file_id')
            ->whereNull('makhzan_file_locations.deleted_at')
            ->whereNull('makhzan_files.deleted_at')
            ->sum('makhzan_files.size');

        return $used + $size <= $space->capacity_bytes;
    }
}

<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Makhzan\Enums\SpaceStatus;
use Makhzan\Exceptions\NoUsableSpaceException;
use Makhzan\Models\MakhzanSpace;

/**
 * Chooses the spaces a new file is written to, in fill order: active spaces with a
 * passing check, sorted by priority, filtered by declared capacity and driver limits.
 */
class SpaceResolver
{
    /**
     * Ordered write candidates for a file of the given size, lowest priority number first.
     *
     * @return list<MakhzanSpace>
     */
    public function candidates(int $size): array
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

    /** The first candidate, or a NoUsableSpaceException naming the reason. */
    public function resolve(int $size): MakhzanSpace
    {
        $candidates = $this->candidates($size);
        if ($candidates === []) {
            throw new NoUsableSpaceException('No active storage space with a passing check can accept this file.');
        }

        return $candidates[0];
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

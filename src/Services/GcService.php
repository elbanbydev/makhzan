<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Makhzan\DriverFactory;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanSpace;
use Throwable;

/**
 * Finds and removes database rows that point at storage that no longer exists:
 * locations on deleted spaces, and (with checkRemote) locations whose copy is
 * gone from its space. Files left with no copies are reported; they are only
 * removed when $purge is set.
 */
class GcService
{
    public function __construct(private readonly DriverFactory $drivers) {}

    /**
     * @return array{dead_space_locations: int, remote_missing_locations: int, empty_files: int, purged_files: int, checked_remote: bool, dry_run: bool}
     */
    public function collect(bool $checkRemote = false, bool $purge = false, bool $dryRun = false): array
    {
        $deadSpace = 0;
        $remoteMissing = 0;

        $deletedSpaceIds = MakhzanSpace::onlyTrashed()->pluck('id');
        foreach (MakhzanFileLocation::query()->whereIn('makhzan_space_id', $deletedSpaceIds)->cursor() as $location) {
            /** @var MakhzanFileLocation $location */
            $deadSpace++;
            if (! $dryRun) {
                $location->forceDelete();
            }
        }

        if ($checkRemote) {
            foreach (MakhzanFileLocation::query()->with('space')->orderBy('id')->cursor() as $location) {
                /** @var MakhzanFileLocation $location */
                /** @var MakhzanSpace|null $space */
                $space = $location->space;
                if ($space === null) {
                    continue;
                }
                try {
                    $exists = $this->drivers->make($space)->exists($location->locator);
                } catch (Throwable) {
                    continue; // unreachable space: keep the row, verify/health owns that signal
                }
                if (! $exists) {
                    $remoteMissing++;
                    if (! $dryRun) {
                        $location->forceDelete();
                    }
                }
            }
        }

        $emptyFiles = 0;
        $purged = 0;
        $fileQuery = MakhzanFile::query()->whereDoesntHave('locations')->orderBy('id');
        foreach ($fileQuery->cursor() as $file) {
            /** @var MakhzanFile $file */
            $emptyFiles++;
            if ($purge) {
                $purged++;
                if (! $dryRun) {
                    $file->forceDelete();
                }
            }
        }

        return [
            'dead_space_locations' => $deadSpace,
            'remote_missing_locations' => $remoteMissing,
            'empty_files' => $emptyFiles,
            'purged_files' => $purged,
            'checked_remote' => $checkRemote,
            'dry_run' => $dryRun,
        ];
    }
}

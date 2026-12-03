<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\Services\GcService;

class GcCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:gc {--check-remote : Ask every space whether each copy still exists} {--purge : Also delete file records left with no copies} {--dry-run : Report only, remove nothing}';

    /** @var string */
    protected $description = 'Remove database rows pointing at storage that no longer exists.';

    public function handle(GcService $gc): int
    {
        $dry = (bool) $this->option('dry-run');
        $result = $gc->collect(
            checkRemote: (bool) $this->option('check-remote'),
            purge: (bool) $this->option('purge'),
            dryRun: $dry,
        );

        $prefix = $dry ? 'would remove' : 'removed';
        $this->info("{$prefix} {$result['dead_space_locations']} locations on deleted spaces.");
        if ($result['checked_remote']) {
            $this->info("{$prefix} {$result['remote_missing_locations']} locations whose copy is gone from its space.");
        }
        if ($result['empty_files'] > 0 && ! $result['purged_files']) {
            $this->warn("{$result['empty_files']} files have no copies left; rerun with --purge to delete those records.");
        }
        if ($result['purged_files'] > 0) {
            $this->info(($dry ? 'would purge' : 'purged')." {$result['purged_files']} empty file records.");
        }

        return self::SUCCESS;
    }
}

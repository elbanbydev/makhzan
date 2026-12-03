<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\Models\MakhzanFile;
use Makhzan\Services\FileStoreService;

class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:prune {--days=30 : Soft-deleted files older than this many days go} {--dry-run : List what would be pruned without deleting}';

    /** @var string */
    protected $description = 'Permanently delete old soft-deleted files and their remote copies.';

    public function handle(FileStoreService $files): int
    {
        $days = max(0, (int) $this->option('days'));
        $dry = (bool) $this->option('dry-run');
        $cutoff = now()->subDays($days);

        $query = MakhzanFile::onlyTrashed()->where('deleted_at', '<=', $cutoff)->orderBy('id');
        $count = 0;
        foreach ($query->cursor() as $file) {
            /** @var MakhzanFile $file */
            $count++;
            if ($dry) {
                $this->line("would prune: #{$file->id} {$file->original_name} ({$file->size} bytes, deleted {$file->deleted_at})");
            } else {
                $files->forceDelete($file);
            }
        }

        $this->info($dry ? "{$count} files would be pruned." : "Pruned {$count} files.");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Makhzan\Console;

use Illuminate\Console\Command;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\FileStoreService;
use Throwable;

class ReplicateCommand extends Command
{
    /** @var string */
    protected $signature = 'makhzan:replicate {from : Source space id} {to : Target space id}';

    /** @var string */
    protected $description = 'Copy every file on one space to another space (verified, source untouched).';

    public function handle(FileStoreService $files): int
    {
        $from = MakhzanSpace::find((int) $this->argument('from'));
        $to = MakhzanSpace::find((int) $this->argument('to'));
        if ($from === null || $to === null) {
            $this->error('Both spaces must exist.');

            return self::FAILURE;
        }
        if ($from->id === $to->id) {
            $this->error('Choose a different target space.');

            return self::FAILURE;
        }

        $fileIds = MakhzanFileLocation::query()->where('makhzan_space_id', $from->id)->distinct()->pluck('makhzan_file_id');
        $copied = $skipped = $failed = 0;
        $this->withProgressBar($fileIds, function (int $fileId) use ($files, $to, &$copied, &$skipped, &$failed): void {
            $file = MakhzanFile::find($fileId);
            if ($file === null) {
                $skipped++;

                return;
            }
            $already = MakhzanFileLocation::query()->where('makhzan_file_id', $file->id)->where('makhzan_space_id', $to->id)->exists();
            if ($already) {
                $skipped++;

                return;
            }
            try {
                $files->copyTo($file, $to);
                $copied++;
            } catch (Throwable $e) {
                $failed++;
                $this->newLine();
                $this->warn("file #{$file->id}: ".$e->getMessage());
            }
        });
        $this->newLine(2);
        $this->info("Replicated {$copied} files to \"{$to->name}\" ({$skipped} skipped, {$failed} failed).");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}

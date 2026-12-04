<?php

declare(strict_types=1);

namespace Storely\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Storely\Enums\LocationRole;
use Storely\Models\StorelyFile;
use Storely\Models\StorelySpace;
use Storely\Services\FileStoreService;

class MirrorFileJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $fileId,
        public readonly int $spaceId,
    ) {
        $queue = config('storely.queue');
        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(FileStoreService $files): void
    {
        $file = StorelyFile::find($this->fileId);
        $space = StorelySpace::find($this->spaceId);
        if ($file === null || $space === null) {
            return; // the file or the space was deleted while the job waited
        }

        $files->copyTo($file, $space, LocationRole::Mirror);
    }
}

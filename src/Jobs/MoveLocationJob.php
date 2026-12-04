<?php

declare(strict_types=1);

namespace Storely\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Storely\Enums\MoveStatus;
use Storely\Enums\SpaceStatus;
use Storely\Events\MoveCompleted;
use Storely\Models\StorelyFileLocation;
use Storely\Models\StorelyMove;
use Storely\Models\StorelySpace;
use Storely\Services\FileStoreService;
use Throwable;

class MoveLocationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $moveId,
        public readonly int $locationId,
    ) {
        $queue = config('storely.queue');
        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(FileStoreService $files): void
    {
        $move = StorelyMove::find($this->moveId);
        $location = StorelyFileLocation::find($this->locationId);
        if ($move === null || $location === null) {
            $this->tally($move, false);

            return;
        }
        /** @var StorelySpace|null $target */
        $target = StorelySpace::find($move->to_space_id);
        if ($target === null) {
            $this->tally($move, false);

            return;
        }

        try {
            $files->move($location, $target);
            $this->tally($move, true);
        } catch (Throwable $e) {
            $this->tally($move, false);
            throw $e;
        }
    }

    private function tally(?StorelyMove $move, bool $ok): void
    {
        if ($move === null) {
            return;
        }

        DB::transaction(function () use ($move, $ok): void {
            /** @var StorelyMove $fresh */
            $fresh = StorelyMove::lockForUpdate()->findOrFail($move->id);
            if ($fresh->status !== MoveStatus::Running) {
                return;
            }
            if ($ok) {
                $fresh->done++;
            } else {
                $fresh->failed++;
            }
            if ($fresh->done + $fresh->failed >= $fresh->total) {
                $fresh->status = $fresh->failed === 0 ? MoveStatus::Completed : MoveStatus::Failed;
                if ($fresh->failed === 0) {
                    // The drained space hosts nothing anymore: park it.
                    StorelySpace::whereKey($fresh->from_space_id)
                        ->where('status', SpaceStatus::Draining->value)
                        ->update(['status' => SpaceStatus::Disabled->value]);
                }
                $fresh->save();
                MoveCompleted::dispatch($fresh);

                return;
            }
            $fresh->save();
        });
    }
}

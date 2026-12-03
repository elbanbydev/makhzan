<?php

declare(strict_types=1);

namespace Makhzan\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Makhzan\Enums\MoveStatus;
use Makhzan\Enums\SpaceStatus;
use Makhzan\Events\MoveCompleted;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanMove;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\FileStoreService;
use Throwable;

class MoveLocationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $moveId,
        public readonly int $locationId,
    ) {
        $queue = config('makhzan.queue');
        if (is_string($queue) && $queue !== '') {
            $this->onQueue($queue);
        }
    }

    public function handle(FileStoreService $files): void
    {
        $move = MakhzanMove::find($this->moveId);
        $location = MakhzanFileLocation::find($this->locationId);
        if ($move === null || $location === null) {
            $this->tally($move, false);

            return;
        }
        /** @var MakhzanSpace|null $target */
        $target = MakhzanSpace::find($move->to_space_id);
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

    private function tally(?MakhzanMove $move, bool $ok): void
    {
        if ($move === null) {
            return;
        }

        DB::transaction(function () use ($move, $ok): void {
            /** @var MakhzanMove $fresh */
            $fresh = MakhzanMove::lockForUpdate()->findOrFail($move->id);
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
                    MakhzanSpace::whereKey($fresh->from_space_id)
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

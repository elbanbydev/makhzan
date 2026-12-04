<?php

declare(strict_types=1);

namespace Storely\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Storely\Enums\MoveStatus;
use Storely\Enums\SpaceStatus;
use Storely\Events\MoveCompleted;
use Storely\Jobs\MoveLocationJob;
use Storely\Models\StorelyFileLocation;
use Storely\Models\StorelyMove;
use Storely\Models\StorelySpace;

/** Safely empties one space into another in the background, with a progress record. */
class DrainService
{
    public function start(StorelySpace $from, StorelySpace $to, ?int $startedBy = null): StorelyMove
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to' => 'Choose a different target space.']);
        }
        if ($to->status !== SpaceStatus::Active || ! $to->hasPassingCheck()) {
            throw ValidationException::withMessages(['to' => 'The target space must be active with a passing check.']);
        }

        $move = DB::transaction(function () use ($from, $to, $startedBy): StorelyMove {
            // Lock the source space row: the "already running" check and the move
            // creation must be atomic, or two concurrent drains can both start.
            $locked = StorelySpace::lockForUpdate()->findOrFail($from->id);
            $busy = StorelyMove::query()->where('status', MoveStatus::Running->value)
                ->where(fn ($q) => $q->where('from_space_id', $locked->id)->orWhere('to_space_id', $locked->id))
                ->lockForUpdate()
                ->exists();
            if ($busy) {
                throw ValidationException::withMessages(['from' => 'A move involving this space is already running.']);
            }

            $locked->status = SpaceStatus::Draining;
            $locked->save();

            $move = new StorelyMove;
            $move->from_space_id = $locked->id;
            $move->to_space_id = $to->id;
            $move->started_by = $startedBy;
            $move->total = StorelyFileLocation::query()->where('storely_space_id', $locked->id)->count();
            if ($move->total === 0) {
                $move->status = MoveStatus::Completed;
            }
            $move->save();

            return $move;
        });

        StorelyFileLocation::query()->where('storely_space_id', $from->id)->pluck('id')
            ->each(fn (int $id) => MoveLocationJob::dispatch($move->id, $id));

        if ($move->total === 0) {
            $from->refresh();
            $from->status = SpaceStatus::Disabled;
            $from->save();
            MoveCompleted::dispatch($move);
        }

        return $move->fresh() ?? $move;
    }
}

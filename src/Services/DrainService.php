<?php

declare(strict_types=1);

namespace Makhzan\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Makhzan\Enums\MoveStatus;
use Makhzan\Enums\SpaceStatus;
use Makhzan\Jobs\MoveLocationJob;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Models\MakhzanMove;
use Makhzan\Models\MakhzanSpace;

/** Safely empties one space into another in the background, with a progress record. */
class DrainService
{
    public function start(MakhzanSpace $from, MakhzanSpace $to, ?int $startedBy = null): MakhzanMove
    {
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['to' => 'Choose a different target space.']);
        }
        if ($to->status !== SpaceStatus::Active || ! $to->hasPassingCheck()) {
            throw ValidationException::withMessages(['to' => 'The target space must be active with a passing check.']);
        }
        $busy = MakhzanMove::query()->where('status', MoveStatus::Running->value)
            ->where(fn ($q) => $q->where('from_space_id', $from->id)->orWhere('to_space_id', $from->id))
            ->exists();
        if ($busy) {
            throw ValidationException::withMessages(['from' => 'A move involving this space is already running.']);
        }

        $move = DB::transaction(function () use ($from, $to, $startedBy): MakhzanMove {
            $from->status = SpaceStatus::Draining;
            $from->save();

            $move = new MakhzanMove;
            $move->from_space_id = $from->id;
            $move->to_space_id = $to->id;
            $move->started_by = $startedBy;
            $move->total = MakhzanFileLocation::query()->where('makhzan_space_id', $from->id)->count();
            if ($move->total === 0) {
                $move->status = MoveStatus::Completed;
            }
            $move->save();

            return $move;
        });

        MakhzanFileLocation::query()->where('makhzan_space_id', $from->id)->pluck('id')
            ->each(fn (int $id) => MoveLocationJob::dispatch($move->id, $id));

        if ($move->total === 0) {
            $from->status = SpaceStatus::Disabled;
            $from->save();
        }

        return $move->fresh() ?? $move;
    }
}

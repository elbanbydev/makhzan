<?php

declare(strict_types=1);

namespace Storely\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Storely\Enums\MoveStatus;

/**
 * Progress record of a background drain between two spaces.
 *
 * @property int $id
 * @property int $from_space_id
 * @property int $to_space_id
 * @property int $total
 * @property int $done
 * @property int $failed
 * @property MoveStatus $status
 * @property int|null $started_by
 */
class StorelyMove extends Model
{
    use SoftDeletes;

    protected $table = 'storely_moves';

    /** @var array<string, mixed> */
    protected $attributes = ['total' => 0, 'done' => 0, 'failed' => 0, 'status' => 'running'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['status' => MoveStatus::class];
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function from(): BelongsTo
    {
        return $this->belongsTo(StorelySpace::class, 'from_space_id');
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function to(): BelongsTo
    {
        return $this->belongsTo(StorelySpace::class, 'to_space_id');
    }

    public function percent(): int
    {
        return $this->total === 0 ? 100 : (int) floor((($this->done + $this->failed) / $this->total) * 100);
    }
}

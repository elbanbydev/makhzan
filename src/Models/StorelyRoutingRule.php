<?php

declare(strict_types=1);

namespace Storely\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One routing rule: files of a category (and optional size range) go to a space.
 * Rules are evaluated by ascending priority; every matching rule adds its space
 * to the write candidates in order. Spaces no rule claims follow in plain fill order.
 *
 * @property int $id
 * @property string $name
 * @property int $priority
 * @property string $category
 * @property int|null $min_size
 * @property int|null $max_size
 * @property int $storely_space_id
 * @property int|null $mirror_space_id
 * @property bool $is_active
 */
class StorelyRoutingRule extends Model
{
    use SoftDeletes;

    public const ANY = 'any';

    protected $table = 'storely_routing_rules';

    /** @var array<string, mixed> */
    protected $attributes = ['priority' => 100, 'category' => 'any', 'is_active' => true];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'min_size' => 'integer',
            'max_size' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(StorelySpace::class, 'storely_space_id');
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function mirror(): BelongsTo
    {
        return $this->belongsTo(StorelySpace::class, 'mirror_space_id');
    }

    public function matches(int $size, string $category): bool
    {
        if ($this->category !== self::ANY && $this->category !== $category) {
            return false;
        }
        if ($this->min_size !== null && $size < $this->min_size) {
            return false;
        }

        return ! ($this->max_size !== null && $size > $this->max_size);
    }
}

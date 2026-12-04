<?php

declare(strict_types=1);

namespace Storely\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Storely\Enums\LocationRole;

/**
 * One copy of a file on one space.
 *
 * @property int $id
 * @property int $storely_file_id
 * @property int $storely_space_id
 * @property string $locator
 * @property LocationRole $role
 * @property Carbon|null $verified_at
 */
class StorelyFileLocation extends Model
{
    use SoftDeletes;

    protected $table = 'storely_file_locations';

    /** @var array<string, mixed> */
    protected $attributes = ['role' => 'primary'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'role' => LocationRole::class,
            'verified_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<StorelyFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(StorelyFile::class, 'storely_file_id');
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(StorelySpace::class, 'storely_space_id');
    }
}

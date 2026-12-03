<?php

declare(strict_types=1);

namespace Makhzan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Makhzan\Enums\LocationRole;

/**
 * One copy of a file on one space.
 *
 * @property int $id
 * @property int $makhzan_file_id
 * @property int $makhzan_space_id
 * @property string $locator
 * @property LocationRole $role
 * @property Carbon|null $verified_at
 */
class MakhzanFileLocation extends Model
{
    use SoftDeletes;

    protected $table = 'makhzan_file_locations';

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

    /** @return BelongsTo<MakhzanFile, $this> */
    public function file(): BelongsTo
    {
        return $this->belongsTo(MakhzanFile::class, 'makhzan_file_id');
    }

    /** @return BelongsTo<MakhzanSpace, $this> */
    public function space(): BelongsTo
    {
        return $this->belongsTo(MakhzanSpace::class, 'makhzan_space_id');
    }
}

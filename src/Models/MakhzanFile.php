<?php

declare(strict_types=1);

namespace Makhzan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A stored file, addressed by content (sha256 + size). One row per unique payload,
 * with one or more locations on storage spaces.
 *
 * @property int $id
 * @property string $sha256
 * @property int $size
 * @property string $original_name
 * @property string|null $mime
 * @property Carbon|null $deleted_at
 */
class MakhzanFile extends Model
{
    use SoftDeletes;

    protected $table = 'makhzan_files';

    protected $fillable = ['original_name', 'mime'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return HasMany<MakhzanFileLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(MakhzanFileLocation::class, 'makhzan_file_id');
    }
}

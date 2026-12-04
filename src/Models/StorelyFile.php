<?php

declare(strict_types=1);

namespace Storely\Models;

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
class StorelyFile extends Model
{
    use SoftDeletes;

    protected $table = 'storely_files';

    protected $fillable = ['original_name', 'mime'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return ['size' => 'integer'];
    }

    /** @return HasMany<StorelyFileLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(StorelyFileLocation::class, 'storely_file_id');
    }
}

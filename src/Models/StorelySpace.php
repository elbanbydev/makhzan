<?php

declare(strict_types=1);

namespace Storely\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;

/**
 * A named storage space (a bucket, a Drive folder, a Telegram channel, a local disk).
 *
 * @property int $id
 * @property string $name
 * @property SpaceDriver $driver
 * @property SpaceStatus $status
 * @property int $priority
 * @property int|null $capacity_bytes
 * @property array<string, string> $credentials
 * @property int|null $mirror_space_id
 * @property string|null $checked_config_hash
 * @property Carbon|null $last_checked_at
 * @property bool $last_check_ok
 * @property string|null $last_check_message
 */
class StorelySpace extends Model
{
    use SoftDeletes;

    protected $table = 'storely_spaces';

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'disabled', 'last_check_ok' => false, 'priority' => 100];

    protected $fillable = ['name'];

    /** Secrets never leave the model in a serialized form. @var list<string> */
    protected $hidden = ['credentials', 'checked_config_hash'];

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'driver' => SpaceDriver::class,
            'status' => SpaceStatus::class,
            'credentials' => 'encrypted:array',
            'capacity_bytes' => 'integer',
            'priority' => 'integer',
            'last_checked_at' => 'datetime',
            'last_check_ok' => 'boolean',
        ];
    }

    /** @return HasMany<StorelyFileLocation, $this> */
    public function locations(): HasMany
    {
        return $this->hasMany(StorelyFileLocation::class, 'storely_space_id');
    }

    /** @return BelongsTo<StorelySpace, $this> */
    public function mirror(): BelongsTo
    {
        return $this->belongsTo(self::class, 'mirror_space_id');
    }

    public function configHash(): string
    {
        $credentials = $this->credentials;
        ksort($credentials);

        return hash('sha256', $this->driver->value.'|'.json_encode($credentials));
    }

    /** True when the stored credentials are exactly the ones that passed the live check. */
    public function hasPassingCheck(): bool
    {
        return $this->last_check_ok && $this->checked_config_hash !== null && hash_equals($this->checked_config_hash, $this->configHash());
    }

    /**
     * Which credential fields are filled, without their values.
     *
     * @return list<string>
     */
    public function filledFields(): array
    {
        return array_keys(array_filter($this->credentials, fn (string $v) => $v !== ''));
    }
}

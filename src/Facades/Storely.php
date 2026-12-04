<?php

declare(strict_types=1);

namespace Storely\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Storely\Services\SpaceService spaces()
 * @method static \Storely\Services\FileStoreService files()
 * @method static \Storely\Services\HealthService health()
 * @method static \Storely\Services\DrainService drains()
 * @method static \Storely\Services\RuleService rules()
 * @method static \Storely\Services\GcService gc()
 * @method static string|null temporaryUrl(\Storely\Models\StorelyFile $file, int $minutes = 5)
 * @method static \Storely\Models\StorelyFile store($stream, string $name, ?string $mime = null, string $category = 'general')
 * @method static \Storely\Models\StorelyFile restore(\Storely\Models\StorelyFile $file)
 * @method static void delete(\Storely\Models\StorelyFile $file)
 * @method static void forceDelete(\Storely\Models\StorelyFile $file)
 * @method static array{stream: resource, space: \Storely\Models\StorelySpace} read(\Storely\Models\StorelyFile $file)
 * @method static \Storely\Models\StorelySpace addSpace(string $name, \Storely\Enums\SpaceDriver $driver, array<string, string|null> $credentials, int $priority = 100, ?int $capacityBytes = null)
 * @method static array<int, array{files: int, bytes: int, percent: int|null, warning: bool}> usage()
 * @method static \Storely\Models\StorelyMove drain(\Storely\Models\StorelySpace $from, \Storely\Models\StorelySpace $to, ?int $startedBy = null)
 *
 * @see \Storely\Storely
 */
class Storely extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Storely\Storely::class;
    }
}

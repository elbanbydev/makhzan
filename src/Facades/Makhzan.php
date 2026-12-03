<?php

declare(strict_types=1);

namespace Makhzan\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Makhzan\Services\SpaceService spaces()
 * @method static \Makhzan\Services\FileStoreService files()
 * @method static \Makhzan\Services\HealthService health()
 * @method static \Makhzan\Services\DrainService drains()
 * @method static \Makhzan\Services\RuleService rules()
 * @method static \Makhzan\Services\GcService gc()
 * @method static string|null temporaryUrl(\Makhzan\Models\MakhzanFile $file, int $minutes = 5)
 * @method static \Makhzan\Models\MakhzanFile store($stream, string $name, ?string $mime = null, string $category = 'general')
 * @method static \Makhzan\Models\MakhzanFile restore(\Makhzan\Models\MakhzanFile $file)
 * @method static void delete(\Makhzan\Models\MakhzanFile $file)
 * @method static void forceDelete(\Makhzan\Models\MakhzanFile $file)
 * @method static array{stream: resource, space: \Makhzan\Models\MakhzanSpace} read(\Makhzan\Models\MakhzanFile $file)
 * @method static \Makhzan\Models\MakhzanSpace addSpace(string $name, \Makhzan\Enums\SpaceDriver $driver, array<string, string|null> $credentials, int $priority = 100, ?int $capacityBytes = null)
 * @method static array<int, array{files: int, bytes: int, percent: int|null, warning: bool}> usage()
 * @method static \Makhzan\Models\MakhzanMove drain(\Makhzan\Models\MakhzanSpace $from, \Makhzan\Models\MakhzanSpace $to, ?int $startedBy = null)
 *
 * @see \Makhzan\Makhzan
 */
class Makhzan extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Makhzan\Makhzan::class;
    }
}

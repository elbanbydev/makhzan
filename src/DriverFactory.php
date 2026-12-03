<?php

declare(strict_types=1);

namespace Makhzan;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use Makhzan\Contracts\StorageDriver;
use Makhzan\Drivers\FlysystemDriver;
use Makhzan\Drivers\GoogleDriveDriver;
use Makhzan\Drivers\TelegramDriver;
use Makhzan\Enums\SpaceDriver;
use Makhzan\Exceptions\MakhzanException;
use Makhzan\Models\MakhzanSpace;

class DriverFactory
{
    public function make(MakhzanSpace $space): StorageDriver
    {
        $c = $space->credentials;

        return match ($space->driver) {
            SpaceDriver::Local => new FlysystemDriver(Storage::build([
                'driver' => 'local',
                'root' => storage_path(trim((string) config('makhzan.local_root', 'app/makhzan'), '/').'/'.$c['root']),
                'throw' => true,
            ])),
            SpaceDriver::R2 => new FlysystemDriver($this->s3(
                'https://'.$c['account_id'].'.r2.cloudflarestorage.com', 'auto', $c,
            )),
            SpaceDriver::B2, SpaceDriver::S3 => new FlysystemDriver($this->s3(
                (string) $c['endpoint'], (string) $c['region'], $c,
            )),
            SpaceDriver::GoogleDrive => new GoogleDriveDriver($c),
            SpaceDriver::Telegram => new TelegramDriver($c),
        };
    }

    /**
     * @param  array<string, string>  $c
     */
    private function s3(string $endpoint, string $region, array $c): Filesystem
    {
        if (! class_exists(AwsS3V3Adapter::class)) {
            throw new MakhzanException(
                'S3-compatible spaces need the Flysystem AWS adapter: composer require league/flysystem-aws-s3-v3'
            );
        }

        return Storage::build([
            'driver' => 's3',
            'key' => $c['access_key'],
            'secret' => $c['secret_key'],
            'region' => $region,
            'bucket' => $c['bucket'],
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => true,
            'throw' => true,
        ]);
    }
}

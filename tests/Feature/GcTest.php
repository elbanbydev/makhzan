<?php

declare(strict_types=1);

use Storely\Contracts\StorageDriver;
use Storely\DriverFactory;
use Storely\Enums\LocationRole;
use Storely\Exceptions\StorelyException;
use Storely\Models\StorelyFile;
use Storely\Models\StorelyFileLocation;
use Storely\Models\StorelySpace;
use Storely\Services\GcService;

function gcWith(StorageDriver $driver): GcService
{
    $factory = new class($driver) extends DriverFactory
    {
        public function __construct(private readonly StorageDriver $driver) {}

        public function make(StorelySpace $space): StorageDriver
        {
            return $this->driver;
        }
    };

    return new GcService($factory);
}

function stubDriver(bool $exists): StorageDriver
{
    return new class($exists) implements StorageDriver
    {
        public function __construct(private readonly bool $existsResult) {}

        public function put(string $key, $stream, ?string $mime = null): string
        {
            return $key;
        }

        public function read(string $locator)
        {
            return streamOf('x');
        }

        public function delete(string $locator): void {}

        public function exists(string $locator): bool
        {
            return $this->existsResult;
        }

        public function test(): string
        {
            return 'ok';
        }
    };
}

it('removes locations whose space was deleted', function () {
    $main = makeLocalSpace('GcMain');
    $gone = makeLocalSpace('GcGone');
    $file = Storely\Facades\Storely::store(streamOf('two copies'), 'gc1.txt');
    $mirror = new StorelyFileLocation;
    $mirror->forceFill([
        'storely_file_id' => $file->id,
        'storely_space_id' => $gone->id,
        'locator' => 'mirror-copy',
        'role' => LocationRole::Mirror,
    ])->save();
    expect(StorelyFileLocation::count())->toBe(2);

    $gone->delete(); // soft-delete the space

    $result = app(GcService::class)->collect();
    expect($result['dead_space_locations'])->toBe(1)
        ->and(StorelyFileLocation::count())->toBe(1)
        ->and(StorelyFileLocation::first()->storely_space_id)->toBe($main->id)
        ->and(StorelyFile::count())->toBe(1); // file survives on the live copy
});

it('reports files with no copies and purges them only with purge', function () {
    makeLocalSpace('GcEmpty');
    $file = Storely\Facades\Storely::store(streamOf('lonely'), 'gc2.txt');
    $file->locations()->forceDelete();

    $result = app(GcService::class)->collect();
    expect($result['empty_files'])->toBe(1)
        ->and($result['purged_files'])->toBe(0)
        ->and(StorelyFile::count())->toBe(1);

    $purged = app(GcService::class)->collect(purge: true);
    expect($purged['purged_files'])->toBe(1)
        ->and(StorelyFile::count())->toBe(0);
});

it('dry run removes nothing', function () {
    $gone = makeLocalSpace('GcDry');
    $file = Storely\Facades\Storely::store(streamOf('dry'), 'gc3.txt');
    $gone->delete();

    $result = app(GcService::class)->collect(dryRun: true);
    expect($result['dead_space_locations'])->toBe(1)
        ->and(StorelyFileLocation::withTrashed()->count())->toBe(1);
});

it('check-remote removes locations whose copy vanished and keeps unreachable ones', function () {
    makeLocalSpace('GcRemote');
    $file = Storely\Facades\Storely::store(streamOf('remote'), 'gc4.txt');

    $missing = gcWith(stubDriver(false))->collect(checkRemote: true);
    expect($missing['remote_missing_locations'])->toBe(1)
        ->and($file->locations()->count())->toBe(0);

    $file2 = Storely\Facades\Storely::store(streamOf('still there'), 'gc5.txt');
    $present = gcWith(stubDriver(true))->collect(checkRemote: true);
    expect($present['remote_missing_locations'])->toBe(0)
        ->and($file2->locations()->count())->toBe(1);
});

it('keeps rows when the space cannot be reached', function () {
    makeLocalSpace('GcDown');
    $file = Storely\Facades\Storely::store(streamOf('down'), 'gc6.txt');

    $down = new class implements StorageDriver
    {
        public function put(string $key, $stream, ?string $mime = null): string
        {
            return $key;
        }

        public function read(string $locator)
        {
            return streamOf('x');
        }

        public function delete(string $locator): void {}

        public function exists(string $locator): bool
        {
            throw new StorelyException('Reaching the space failed.');
        }

        public function test(): string
        {
            return 'ok';
        }
    };

    $result = gcWith($down)->collect(checkRemote: true);
    expect($result['remote_missing_locations'])->toBe(0)
        ->and($file->locations()->count())->toBe(1);
});

it('runs through the artisan command', function () {
    makeLocalSpace('GcCmd');
    $file = Storely\Facades\Storely::store(streamOf('cmd'), 'gc7.txt');
    $file->locations()->forceDelete();

    $this->artisan('storely:gc')->expectsOutputToContain('no copies left')->assertSuccessful();
    $this->artisan('storely:gc --purge')->assertSuccessful();
    expect(StorelyFile::count())->toBe(0);
});

<?php

declare(strict_types=1);

use Illuminate\Contracts\Filesystem\Filesystem;
use Storely\Contracts\StorageDriver;
use Storely\Contracts\SupportsTemporaryUrls;
use Storely\DriverFactory;
use Storely\Drivers\FlysystemDriver;
use Storely\Exceptions\StorelyException;
use Storely\Models\StorelyFile;
use Storely\Models\StorelySpace;
use Storely\Services\FileStoreService;
use Storely\Services\SpaceResolver;
use Storely\Services\SpaceService;

it('delegates temporary urls to the disk', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('temporaryUrl')->once()->with('docs/a.pdf', Mockery::type(DateTimeInterface::class))->andReturn('https://signed.example/docs/a.pdf?sig=1');
    $driver = new FlysystemDriver($disk);

    expect($driver->temporaryUrl('docs/a.pdf', now()->addMinutes(5)))->toBe('https://signed.example/docs/a.pdf?sig=1');
});

it('maps a disk without signing support to a storely exception', function () {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('temporaryUrl')->andThrow(new RuntimeException('This driver does not support creating temporary URLs.'));
    $driver = new FlysystemDriver($disk);

    $driver->temporaryUrl('docs/a.pdf', now()->addMinutes(5));
})->throws(StorelyException::class, 'temporary URLs');

it('returns null when no space holding the file can sign', function () {
    makeLocalSpace('Plain');
    $file = Storely\Facades\Storely::store(streamOf('unsigned'), 'a.txt');

    expect(Storely\Facades\Storely::temporaryUrl($file))->toBeNull();
});

it('signs from the first space whose driver supports it', function () {
    $space = makeLocalSpace('Signable');
    $file = Storely\Facades\Storely::store(streamOf('signed bytes'), 'b.txt');
    $locator = $file->locations()->first()->locator;

    $fake = new class implements StorageDriver, SupportsTemporaryUrls
    {
        /** @var array{0: string, 1: DateTimeInterface}|null */
        public ?array $calledWith = null;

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
            return true;
        }

        public function test(): string
        {
            return 'ok';
        }

        public function temporaryUrl(string $locator, DateTimeInterface $expiresAt): string
        {
            $this->calledWith = [$locator, $expiresAt];

            return 'https://signed.test/'.$locator;
        }
    };

    $factory = new class($fake) extends DriverFactory
    {
        public function __construct(private readonly StorageDriver $driver) {}

        public function make(StorelySpace $space): StorageDriver
        {
            return $this->driver;
        }
    };

    $service = new FileStoreService($factory, app(SpaceResolver::class), app(SpaceService::class));
    $url = $service->temporaryUrl($file, 10);

    expect($url)->toBe('https://signed.test/'.$locator)
        ->and($fake->calledWith)->not->toBeNull()
        ->and($fake->calledWith[1]->greaterThan(now()->addMinutes(9)))->toBeTrue();
    expect($space->id)->toBe($file->locations()->first()->storely_space_id);
});

it('clamps the expiry minutes', function () {
    $file = new StorelyFile;
    $service = app(FileStoreService::class);
    // no locations: null either way, but it must not throw on extreme values
    expect($service->temporaryUrl($file, 0))->toBeNull()
        ->and($service->temporaryUrl($file, 999999))->toBeNull();
});

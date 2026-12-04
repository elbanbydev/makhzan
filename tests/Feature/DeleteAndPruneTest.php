<?php

declare(strict_types=1);

use Storely\DriverFactory;
use Storely\Models\StorelyFile;
use Storely\Models\StorelyFileLocation;
use Storely\Services\FileStoreService;
use Storely\Services\SpaceService;

it('soft-deletes a file and drops it from usage', function () {
    $space = makeLocalSpace('Del', 10, 1000);
    $files = app(FileStoreService::class);
    $file = $files->store(streamOf(str_repeat('a', 100)), 'd.txt');

    expect(app(SpaceService::class)->usage($space)['bytes'])->toBe(100);

    $files->delete($file);

    expect(StorelyFile::find($file->id))->toBeNull()
        ->and(StorelyFile::withTrashed()->find($file->id))->not->toBeNull()
        ->and(app(SpaceService::class)->usage($space->refresh())['bytes'])->toBe(0);
});

it('force-deletes the remote copies and the rows', function () {
    $space = makeLocalSpace('Force', 10);
    $files = app(FileStoreService::class);
    $file = $files->store(streamOf('gone-for-good'), 'f.txt');
    $locator = $file->locations()->first()->locator;
    $driver = app(DriverFactory::class)->make($space);
    expect($driver->exists($locator))->toBeTrue();

    $files->forceDelete($file);

    expect($driver->exists($locator))->toBeFalse()
        ->and(StorelyFile::withTrashed()->find($file->id))->toBeNull()
        ->and(StorelyFileLocation::withTrashed()->where('storely_file_id', $file->id)->count())->toBe(0);
});

it('prunes old trashed files and respects dry-run and the age cutoff', function () {
    makeLocalSpace('Prune', 10);
    $files = app(FileStoreService::class);
    $old = $files->store(streamOf('old'), 'old.txt');
    $new = $files->store(streamOf('new'), 'new.txt');
    $files->delete($old);
    $files->delete($new);
    StorelyFile::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(40)]);

    $this->artisan('storely:prune', ['--days' => 30, '--dry-run' => true])->assertSuccessful();
    expect(StorelyFile::withTrashed()->whereKey($old->id)->exists())->toBeTrue();

    $this->artisan('storely:prune', ['--days' => 30])->assertSuccessful();
    expect(StorelyFile::withTrashed()->whereKey($old->id)->exists())->toBeFalse()
        ->and(StorelyFile::withTrashed()->whereKey($new->id)->exists())->toBeTrue();
});

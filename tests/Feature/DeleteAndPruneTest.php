<?php

declare(strict_types=1);

use Makhzan\DriverFactory;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;
use Makhzan\Services\FileStoreService;
use Makhzan\Services\SpaceService;

it('soft-deletes a file and drops it from usage', function () {
    $space = makeLocalSpace('Del', 10, 1000);
    $files = app(FileStoreService::class);
    $file = $files->store(streamOf(str_repeat('a', 100)), 'd.txt');

    expect(app(SpaceService::class)->usage($space)['bytes'])->toBe(100);

    $files->delete($file);

    expect(MakhzanFile::find($file->id))->toBeNull()
        ->and(MakhzanFile::withTrashed()->find($file->id))->not->toBeNull()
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
        ->and(MakhzanFile::withTrashed()->find($file->id))->toBeNull()
        ->and(MakhzanFileLocation::withTrashed()->where('makhzan_file_id', $file->id)->count())->toBe(0);
});

it('prunes old trashed files and respects dry-run and the age cutoff', function () {
    makeLocalSpace('Prune', 10);
    $files = app(FileStoreService::class);
    $old = $files->store(streamOf('old'), 'old.txt');
    $new = $files->store(streamOf('new'), 'new.txt');
    $files->delete($old);
    $files->delete($new);
    MakhzanFile::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(40)]);

    $this->artisan('makhzan:prune', ['--days' => 30, '--dry-run' => true])->assertSuccessful();
    expect(MakhzanFile::withTrashed()->whereKey($old->id)->exists())->toBeTrue();

    $this->artisan('makhzan:prune', ['--days' => 30])->assertSuccessful();
    expect(MakhzanFile::withTrashed()->whereKey($old->id)->exists())->toBeFalse()
        ->and(MakhzanFile::withTrashed()->whereKey($new->id)->exists())->toBeTrue();
});

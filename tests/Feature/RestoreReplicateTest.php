<?php

declare(strict_types=1);

use Storely\DriverFactory;
use Storely\Exceptions\StorelyException;
use Storely\Models\StorelyFile;
use Storely\Models\StorelyFileLocation;

it('restores a soft-deleted file whose copies are still in place', function () {
    makeLocalSpace('Restore');
    $file = Storely\Facades\Storely::store(streamOf('come back'), 'r1.txt');
    Storely\Facades\Storely::delete($file);
    expect($file->refresh()->trashed())->toBeTrue();

    $restored = Storely\Facades\Storely::restore($file);
    expect($restored->trashed())->toBeFalse()
        ->and($restored->locations()->count())->toBe(1);
    // the copy still serves the bytes
    ['stream' => $stream] = Storely\Facades\Storely::read($restored);
    expect(stream_get_contents($stream))->toBe('come back');
});

it('refuses to restore a file with no copies left', function () {
    makeLocalSpace('RestoreGone');
    $file = Storely\Facades\Storely::store(streamOf('gone'), 'r2.txt');
    Storely\Facades\Storely::delete($file);
    $file->locations()->forceDelete();

    Storely\Facades\Storely::restore($file->refresh());
})->throws(StorelyException::class, 'no copies left');

it('restore on a live file is a no-op', function () {
    makeLocalSpace('RestoreLive');
    $file = Storely\Facades\Storely::store(streamOf('live'), 'r3.txt');

    expect(Storely\Facades\Storely::restore($file)->trashed())->toBeFalse();
});

it('replicates every file on a space to another space', function () {
    $from = makeLocalSpace('RepFrom');
    $to = makeLocalSpace('RepTo', 200);
    Storely\Facades\Storely::store(streamOf('one'), 'rep1.txt');
    Storely\Facades\Storely::store(streamOf('two'), 'rep2.txt');

    $this->artisan("storely:replicate {$from->id} {$to->id}")
        ->expectsOutputToContain('Replicated 2 files')
        ->assertSuccessful();

    expect(StorelyFileLocation::where('storely_space_id', $to->id)->count())->toBe(2);
    // the copies on the target serve the same bytes
    $file = StorelyFile::where('original_name', 'rep1.txt')->firstOrFail();
    $location = StorelyFileLocation::where('storely_file_id', $file->id)->where('storely_space_id', $to->id)->firstOrFail();
    expect(stream_get_contents(app(DriverFactory::class)->make($to)->read($location->locator)))->toBe('one');
});

it('skips files already on the target and rejects a same-space run', function () {
    $from = makeLocalSpace('RepFrom2');
    $to = makeLocalSpace('RepTo2', 200);
    $file = Storely\Facades\Storely::store(streamOf('dup'), 'rep3.txt');
    Storely\Facades\Storely::files()->copyTo($file, $to);

    $this->artisan("storely:replicate {$from->id} {$to->id}")
        ->expectsOutputToContain('Replicated 0 files')
        ->assertSuccessful();
    expect(StorelyFileLocation::where('storely_space_id', $to->id)->count())->toBe(1);

    $this->artisan("storely:replicate {$from->id} {$from->id}")->assertFailed();
    $this->artisan("storely:replicate {$from->id} 999")->assertFailed();
});

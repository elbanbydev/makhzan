<?php

declare(strict_types=1);

use Makhzan\DriverFactory;
use Makhzan\Exceptions\MakhzanException;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanFileLocation;

it('restores a soft-deleted file whose copies are still in place', function () {
    makeLocalSpace('Restore');
    $file = Makhzan\Facades\Makhzan::store(streamOf('come back'), 'r1.txt');
    Makhzan\Facades\Makhzan::delete($file);
    expect($file->refresh()->trashed())->toBeTrue();

    $restored = Makhzan\Facades\Makhzan::restore($file);
    expect($restored->trashed())->toBeFalse()
        ->and($restored->locations()->count())->toBe(1);
    // the copy still serves the bytes
    ['stream' => $stream] = Makhzan\Facades\Makhzan::read($restored);
    expect(stream_get_contents($stream))->toBe('come back');
});

it('refuses to restore a file with no copies left', function () {
    makeLocalSpace('RestoreGone');
    $file = Makhzan\Facades\Makhzan::store(streamOf('gone'), 'r2.txt');
    Makhzan\Facades\Makhzan::delete($file);
    $file->locations()->forceDelete();

    Makhzan\Facades\Makhzan::restore($file->refresh());
})->throws(MakhzanException::class, 'no copies left');

it('restore on a live file is a no-op', function () {
    makeLocalSpace('RestoreLive');
    $file = Makhzan\Facades\Makhzan::store(streamOf('live'), 'r3.txt');

    expect(Makhzan\Facades\Makhzan::restore($file)->trashed())->toBeFalse();
});

it('replicates every file on a space to another space', function () {
    $from = makeLocalSpace('RepFrom');
    $to = makeLocalSpace('RepTo', 200);
    Makhzan\Facades\Makhzan::store(streamOf('one'), 'rep1.txt');
    Makhzan\Facades\Makhzan::store(streamOf('two'), 'rep2.txt');

    $this->artisan("makhzan:replicate {$from->id} {$to->id}")
        ->expectsOutputToContain('Replicated 2 files')
        ->assertSuccessful();

    expect(MakhzanFileLocation::where('makhzan_space_id', $to->id)->count())->toBe(2);
    // the copies on the target serve the same bytes
    $file = MakhzanFile::where('original_name', 'rep1.txt')->firstOrFail();
    $location = MakhzanFileLocation::where('makhzan_file_id', $file->id)->where('makhzan_space_id', $to->id)->firstOrFail();
    expect(stream_get_contents(app(DriverFactory::class)->make($to)->read($location->locator)))->toBe('one');
});

it('skips files already on the target and rejects a same-space run', function () {
    $from = makeLocalSpace('RepFrom2');
    $to = makeLocalSpace('RepTo2', 200);
    $file = Makhzan\Facades\Makhzan::store(streamOf('dup'), 'rep3.txt');
    Makhzan\Facades\Makhzan::files()->copyTo($file, $to);

    $this->artisan("makhzan:replicate {$from->id} {$to->id}")
        ->expectsOutputToContain('Replicated 0 files')
        ->assertSuccessful();
    expect(MakhzanFileLocation::where('makhzan_space_id', $to->id)->count())->toBe(1);

    $this->artisan("makhzan:replicate {$from->id} {$from->id}")->assertFailed();
    $this->artisan("makhzan:replicate {$from->id} 999")->assertFailed();
});

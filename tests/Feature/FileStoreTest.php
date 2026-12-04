<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Storely\DriverFactory;
use Storely\Enums\LocationRole;
use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;
use Storely\Events\FileStored;
use Storely\Events\SpaceFailover;
use Storely\Exceptions\AllSpacesFailedException;
use Storely\Exceptions\NoUsableSpaceException;
use Storely\Exceptions\StorelyException;
use Storely\Models\StorelyFile;
use Storely\Services\FileStoreService;
use Storely\Services\SpaceService;

function store(string $contents, string $name = 'file.txt'): StorelyFile
{
    return app(FileStoreService::class)->store(streamOf($contents), $name);
}

it('stores a file on the first writable space in fill order and reads it back', function () {
    Event::fake([FileStored::class]);
    $b = makeLocalSpace('Second', 20);
    $a = makeLocalSpace('First', 10);

    $file = store('priority-test', 'report.pdf');

    expect($file->locations)->toHaveCount(1)
        ->and($file->locations->first()->storely_space_id)->toBe($a->id)
        ->and($file->sha256)->toBe(hash('sha256', 'priority-test'))
        ->and($file->original_name)->toBe('report.pdf');

    $read = app(FileStoreService::class)->read($file);
    expect(stream_get_contents($read['stream']))->toBe('priority-test')
        ->and($read['space']->id)->toBe($a->id);

    Event::assertDispatched(FileStored::class, fn ($e) => $e->file->id === $file->id && $e->deduplicated === false);
});

it('deduplicates identical content', function () {
    makeLocalSpace('Dedup');
    $first = store('same-bytes', 'a.txt');
    $second = store('same-bytes', 'b.txt');

    expect($second->id)->toBe($first->id)
        ->and(StorelyFile::count())->toBe(1);
});

it('skips a full space and fills the next one', function () {
    $full = makeLocalSpace('Tiny', 10, 5); // 5 bytes of capacity
    $next = makeLocalSpace('Roomy', 20);

    $file = store('more-than-five-bytes');

    expect($file->locations->first()->storely_space_id)->toBe($next->id);
});

it('fails over to the next space when the first write fails', function () {
    Event::fake([SpaceFailover::class]);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'boom'], 500)]);

    $spaces = app(SpaceService::class);
    $tg = $spaces->create('Telegram', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    forcePassingCheck($tg);
    $spaces->setStatus($tg->refresh(), SpaceStatus::Active);
    $local = makeLocalSpace('Fallback', 20);

    $file = store('failover-bytes');

    expect($file->locations->first()->storely_space_id)->toBe($local->id);
    Event::assertDispatched(SpaceFailover::class, fn ($e) => $e->from->id === $tg->id && $e->to->id === $local->id);
});

it('throws NoUsableSpaceException when nothing can accept the file', function () {
    store('x');
})->throws(NoUsableSpaceException::class);

it('throws AllSpacesFailedException with per-space reasons when every write fails', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'boom'], 500)]);
    $spaces = app(SpaceService::class);
    $tg = $spaces->create('Telegram', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    forcePassingCheck($tg);
    $spaces->setStatus($tg->refresh(), SpaceStatus::Active);

    try {
        store('x');
        $this->fail('expected AllSpacesFailedException');
    } catch (AllSpacesFailedException $e) {
        expect($e->failures)->toHaveKey($tg->id);
    }
});

it('rejects empty and oversized uploads', function () {
    makeLocalSpace('Limits');
    store('');
})->throws(StorelyException::class, 'empty');

it('enforces the configured upload limit', function () {
    config()->set('storely.max_upload_bytes', 10);
    makeLocalSpace('Limits2');

    store(str_repeat('a', 11));
})->throws(StorelyException::class, 'maximum');

it('respects the telegram per-file limit when routing', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1, 'document' => ['file_id' => 'F']]])]);
    $spaces = app(SpaceService::class);
    $tg = $spaces->create('Telegram', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    forcePassingCheck($tg);
    $spaces->setStatus($tg->refresh(), SpaceStatus::Active);
    $local = makeLocalSpace('Big', 20);

    $file = store(str_repeat('a', 21 * 1024 * 1024)); // over telegram's 20 MB cap

    expect($file->locations->first()->storely_space_id)->toBe($local->id);
});

it('reads through a mirror when the primary copy is gone', function () {
    $a = makeLocalSpace('Primary', 10);
    $b = makeLocalSpace('Mirror', 20);
    $files = app(FileStoreService::class);

    $file = store('mirror-read');
    $files->copyTo($file, $b);
    expect($file->locations()->count())->toBe(2);

    // Wipe the primary space's objects.
    $primaryLocation = $file->locations()->where('storely_space_id', $a->id)->first();
    $files->removeLocation($primaryLocation);

    $read = $files->read($file->refresh());
    expect(stream_get_contents($read['stream']))->toBe('mirror-read')
        ->and($read['space']->id)->toBe($b->id)
        // the mirror copy was promoted to primary
        ->and($file->locations()->first()->role)->toBe(LocationRole::Primary);
});

it('verifies copies by sha256 and is idempotent', function () {
    $a = makeLocalSpace('Source', 10);
    $b = makeLocalSpace('Copy', 20);
    $files = app(FileStoreService::class);

    $file = store('copy-verify');
    $first = $files->copyTo($file, $b);
    $second = $files->copyTo($file, $b);

    expect($second->id)->toBe($first->id)
        ->and($file->locations()->count())->toBe(2);
});

it('moves a location and deletes the old copy', function () {
    $a = makeLocalSpace('From', 10);
    $b = makeLocalSpace('To', 20);
    $files = app(FileStoreService::class);

    $file = store('move-me');
    $location = $file->locations()->first();
    $oldLocator = $location->locator;

    $files->move($location, $b);

    expect($file->locations()->count())->toBe(1)
        ->and($file->locations()->first()->storely_space_id)->toBe($b->id);
    $fromDriver = app(DriverFactory::class)->make($a);
    expect($fromDriver->exists($oldLocator))->toBeFalse();
});

it('refuses to remove the last copy', function () {
    makeLocalSpace('Only', 10);
    $file = store('last-copy');

    app(FileStoreService::class)->removeLocation($file->locations()->first());
})->throws(StorelyException::class, 'last copy');

it('sanitizes stored file names', function () {
    makeLocalSpace('Names', 10);
    $file = store('x', '../../../etc/passwd');

    expect($file->original_name)->toBe('passwd');
});

it('refuses to write to a space whose credentials changed after the check', function () {
    $a = makeLocalSpace('Stale', 10);
    $spaces = app(SpaceService::class);
    $spaces->update($a, 'Stale', ['root' => 'changed-root']); // disables + clears the check

    store('x');
})->throws(NoUsableSpaceException::class);

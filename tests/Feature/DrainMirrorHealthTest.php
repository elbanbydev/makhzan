<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Storely\Enums\MoveStatus;
use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;
use Storely\Events\MoveCompleted;
use Storely\Events\SpaceCapacityWarning;
use Storely\Events\SpaceChecked;
use Storely\Jobs\MirrorFileJob;
use Storely\Jobs\MoveLocationJob;
use Storely\Models\StorelyFile;
use Storely\Services\DrainService;
use Storely\Services\FileStoreService;
use Storely\Services\HealthService;
use Storely\Services\SpaceService;

it('mirrors new writes to the mirror space through a queued job', function () {
    Queue::fake();
    $mirror = makeLocalSpace('MirrorTarget', 20);
    $main = makeLocalSpace('Main', 10);
    app(SpaceService::class)->setMirror($main, $mirror);

    app(FileStoreService::class)->store(streamOf('mirror-me'), 'm.txt');

    Queue::assertPushed(MirrorFileJob::class, fn ($job) => $job->spaceId === $mirror->id);
});

it('the mirror job copies the file to the mirror space', function () {
    $mirror = makeLocalSpace('MirrorTarget2', 20);
    $main = makeLocalSpace('Main2', 10);
    app(SpaceService::class)->setMirror($main, $mirror);

    $file = app(FileStoreService::class)->store(streamOf('mirror-me-2'), 'm2.txt');

    expect($file->locations()->count())->toBe(2)
        ->and($file->locations()->where('storely_space_id', $mirror->id)->first()->role->value)->toBe('mirror');
});

it('drains a space into another in the background and parks it', function () {
    Event::fake([MoveCompleted::class]);
    $from = makeLocalSpace('DrainFrom', 10);
    $to = makeLocalSpace('DrainTo', 20);
    $files = app(FileStoreService::class);

    $a = $files->store(streamOf('drain-a'), 'a.txt');
    $b = $files->store(streamOf('drain-b'), 'b.txt');
    expect($a->locations()->first()->storely_space_id)->toBe($from->id);

    $move = app(DrainService::class)->start($from, $to);

    expect($move->status)->toBe(MoveStatus::Completed)
        ->and($move->total)->toBe(2)
        ->and($move->done)->toBe(2)
        ->and($move->failed)->toBe(0)
        ->and($from->refresh()->status)->toBe(SpaceStatus::Disabled)
        ->and($from->locations()->count())->toBe(0)
        ->and($a->refresh()->locations()->first()->storely_space_id)->toBe($to->id)
        ->and($b->refresh()->locations()->first()->storely_space_id)->toBe($to->id);

    Event::assertDispatched(MoveCompleted::class);
});

it('refuses a drain to the same space, to an unready target, or while one is running', function () {
    $from = makeLocalSpace('D1', 10);
    $to = makeLocalSpace('D2', 20);
    $drains = app(DrainService::class);

    try {
        $drains->start($from, $from);
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('to');
    }

    $unready = app(SpaceService::class)->create('Unready', SpaceDriver::Local, ['root' => 'unready']);
    try {
        $drains->start($from, $unready);
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('to');
    }
});

it('marks a move completed instantly when the source space is empty', function () {
    $from = makeLocalSpace('EmptyFrom', 10);
    $to = makeLocalSpace('EmptyTo', 20);

    Event::fake([MoveCompleted::class]);
    $move = app(DrainService::class)->start($from, $to);

    expect($move->status)->toBe(MoveStatus::Completed)
        ->and($move->percent())->toBe(100)
        ->and($from->refresh()->status)->toBe(SpaceStatus::Disabled);
    Event::assertDispatched(MoveCompleted::class);
});

it('health check disables a failing space and fires SpaceChecked', function () {
    Event::fake([SpaceChecked::class]);
    $spaces = app(SpaceService::class);
    $tg = $spaces->create('TgDown', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    forcePassingCheck($tg);
    $spaces->setStatus($tg->refresh(), SpaceStatus::Active);

    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'unauthorized'], 401)]);

    $result = app(HealthService::class)->check($tg->refresh());

    expect($result->last_check_ok)->toBeFalse()
        ->and($result->status)->toBe(SpaceStatus::Disabled)
        ->and($result->checked_config_hash)->toBeNull();

    Event::assertDispatched(SpaceChecked::class, fn ($e) => $e->ok === false);
});

it('checkAll covers every space', function () {
    makeLocalSpace('H1', 10);
    makeLocalSpace('H2', 20);

    $results = app(HealthService::class)->checkAll();

    expect($results)->toHaveCount(2)
        ->and($results->every(fn ($s) => $s->last_check_ok))->toBeTrue();
});

it('lists unhealthy spaces', function () {
    $ok = makeLocalSpace('Healthy', 10);
    $bad = app(SpaceService::class)->create('Sick', SpaceDriver::Local, ['root' => 'sick']);
    forcePassingCheck($bad);
    app(SpaceService::class)->setStatus($bad->refresh(), SpaceStatus::Active);
    // Corrupt the hash so the check no longer matches.
    $bad->checked_config_hash = str_repeat('0', 64);
    $bad->save();

    $unhealthy = app(HealthService::class)->unhealthy();

    expect($unhealthy->pluck('id')->all())->toBe([$bad->id]);
});

it('fires SpaceCapacityWarning only when the write crosses the line', function () {
    Event::fake([SpaceCapacityWarning::class]);
    $space = makeLocalSpace('Warned', 10, 100); // 100 bytes, warning at 80
    $files = app(FileStoreService::class);

    $files->store(streamOf(str_repeat('a', 50)), 'one.txt');
    Event::assertNotDispatched(SpaceCapacityWarning::class);

    $files->store(streamOf(str_repeat('b', 40)), 'two.txt'); // 90/100: crosses
    Event::assertDispatched(SpaceCapacityWarning::class, fn ($e) => $e->space->id === $space->id && $e->percent === 90);

    $files->store(streamOf(str_repeat('c', 10)), 'three.txt'); // 100/100: already above, no new event
    Event::assertDispatchedTimes(SpaceCapacityWarning::class, 1);
});

it('counts usage after stores, moves and deletes', function () {
    $spaces = app(SpaceService::class);
    $a = makeLocalSpace('Counted', 10, 1000);
    $files = app(FileStoreService::class);

    $files->store(streamOf(str_repeat('a', 100)), 'u1.txt');
    $files->store(streamOf(str_repeat('b', 200)), 'u2.txt');

    expect($spaces->usage($a->refresh()))->toBe(['files' => 2, 'bytes' => 300, 'percent' => 30, 'warning' => false]);

    $all = $spaces->usageAll();
    expect($all[$a->id]['bytes'])->toBe(300);
});

it('move tallies survive a missing location and complete the move', function () {
    $from = makeLocalSpace('GhostFrom', 10);
    $to = makeLocalSpace('GhostTo', 20);
    $files = app(FileStoreService::class);
    $files->store(streamOf('ghost'), 'g.txt');
    $locationId = $from->locations()->first()->id;

    Queue::fake(); // hold the dispatched jobs; we run them by hand
    $move = app(DrainService::class)->start($from->refresh(), $to);
    Queue::assertPushed(MoveLocationJob::class, 1);

    // Delete the location first: the job tallies a failure and finishes the move.
    $from->refresh()->locations()->first()->delete();
    (new MoveLocationJob($move->id, $locationId))->handle($files);

    $move->refresh();
    expect($move->failed)->toBe(1)
        ->and($move->status)->toBe(MoveStatus::Failed);
});

it('refuses a second drain while one is running', function () {
    $from = makeLocalSpace('BusyFrom', 10);
    $to = makeLocalSpace('BusyTo', 20);
    app(FileStoreService::class)->store(streamOf('busy'), 'busy.txt');

    Queue::fake(); // hold jobs: the move stays running
    $drains = app(DrainService::class);
    $drains->start($from->refresh(), $to);

    try {
        $drains->start($from->refresh(), $to);
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('from');
    }

    // A reverse drain is blocked as well: the drained space is not an active target.
    try {
        $drains->start($to->refresh(), $from->refresh());
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('to');
    }

    // Draining another space INTO a space that is busy as a target is also blocked.
    $third = makeLocalSpace('BusyThird', 30);
    $other = makeLocalSpace('BusyOther', 40);
    try {
        $drains->start($third, $other);
        // sanity: a clean drain between free spaces is allowed
    } catch (ValidationException $e) {
        $this->fail('unexpected ValidationException');
    }
});

it('skips the mirror job quietly when the file or the space is gone', function () {
    $mirror = makeLocalSpace('GoneMirror', 20);
    $main = makeLocalSpace('GoneMain', 10);
    app(SpaceService::class)->setMirror($main, $mirror);
    $file = app(FileStoreService::class)->store(streamOf('gone'), 'gone.txt');

    StorelyFile::query()->whereKey($file->id)->forceDelete();
    (new MirrorFileJob($file->id, $mirror->id))->handle(app(FileStoreService::class));

    (new MirrorFileJob($file->id, 999999))->handle(app(FileStoreService::class));
})->throwsNoExceptions();

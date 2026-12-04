<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Storely\DriverFactory;
use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;
use Storely\Facades\Storely;
use Storely\Models\StorelyFile;
use Storely\Services\FileStoreService;
use Storely\Services\SpaceService;

it('exposes the manager through the facade', function () {
    $space = Storely::addSpace('Facade Space', SpaceDriver::Local, ['root' => 'facade'], 10, 1000);
    Storely::spaces()->check($space);
    Storely::spaces()->setStatus($space->refresh(), SpaceStatus::Active);

    $file = Storely::store(streamOf('via-facade'), 'f.txt');
    expect($file)->toBeInstanceOf(StorelyFile::class);

    $read = Storely::read($file);
    expect(stream_get_contents($read['stream']))->toBe('via-facade');

    $usage = Storely::usage();
    expect($usage[$space->id]['bytes'])->toBe(10);
});

it('runs the usage command', function () {
    $a = makeLocalSpace('Cmd A', 10, 2048);
    makeLocalSpace('Cmd B', 20);
    app(FileStoreService::class)->store(streamOf('cmd-bytes'), 'c.txt');

    $this->artisan('storely:usage')
        ->expectsOutputToContain('Cmd A')
        ->expectsOutputToContain('Cmd B')
        ->assertSuccessful();
});

it('runs the health command for all spaces and for one', function () {
    makeLocalSpace('HC', 10);

    $this->artisan('storely:health')->assertSuccessful();
    $this->artisan('storely:health', ['--space' => 'HC'])->assertSuccessful();
    $this->artisan('storely:health', ['--space' => 'missing'])->assertFailed();
});

it('fails the health command when a check fails', function () {
    $spaces = app(SpaceService::class);
    $tg = $spaces->create('TgFail', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'x'], 500)]);

    $this->artisan('storely:health', ['--space' => 'TgFail'])->assertFailed();
});

it('verifies stored copies and flags missing ones', function () {
    $space = makeLocalSpace('VerifyMe', 10);
    $files = app(FileStoreService::class);
    $file = $files->store(streamOf('verify-bytes'), 'v.txt');

    $this->artisan('storely:verify')->assertSuccessful();
    $this->artisan('storely:verify', ['--space' => 'VerifyMe'])->assertSuccessful();
    $this->artisan('storely:verify', ['--space' => 'nope'])->assertFailed();

    // Delete the object behind the package's back.
    $driver = app(DriverFactory::class)->make($space);
    $driver->delete($file->locations()->first()->locator);

    $this->artisan('storely:verify')->assertFailed();
    expect($file->locations()->first()->verified_at)->not->toBeNull();
});

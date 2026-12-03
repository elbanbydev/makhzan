<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Makhzan\DriverFactory;
use Makhzan\Enums\SpaceDriver;
use Makhzan\Enums\SpaceStatus;
use Makhzan\Facades\Makhzan;
use Makhzan\Models\MakhzanFile;
use Makhzan\Services\FileStoreService;
use Makhzan\Services\SpaceService;

it('exposes the manager through the facade', function () {
    $space = Makhzan::addSpace('Facade Space', SpaceDriver::Local, ['root' => 'facade'], 10, 1000);
    Makhzan::spaces()->check($space);
    Makhzan::spaces()->setStatus($space->refresh(), SpaceStatus::Active);

    $file = Makhzan::store(streamOf('via-facade'), 'f.txt');
    expect($file)->toBeInstanceOf(MakhzanFile::class);

    $read = Makhzan::read($file);
    expect(stream_get_contents($read['stream']))->toBe('via-facade');

    $usage = Makhzan::usage();
    expect($usage[$space->id]['bytes'])->toBe(10);
});

it('runs the usage command', function () {
    $a = makeLocalSpace('Cmd A', 10, 2048);
    makeLocalSpace('Cmd B', 20);
    app(FileStoreService::class)->store(streamOf('cmd-bytes'), 'c.txt');

    $this->artisan('makhzan:usage')
        ->expectsOutputToContain('Cmd A')
        ->expectsOutputToContain('Cmd B')
        ->assertSuccessful();
});

it('runs the health command for all spaces and for one', function () {
    makeLocalSpace('HC', 10);

    $this->artisan('makhzan:health')->assertSuccessful();
    $this->artisan('makhzan:health', ['--space' => 'HC'])->assertSuccessful();
    $this->artisan('makhzan:health', ['--space' => 'missing'])->assertFailed();
});

it('fails the health command when a check fails', function () {
    $spaces = app(SpaceService::class);
    $tg = $spaces->create('TgFail', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100'], 10);
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'x'], 500)]);

    $this->artisan('makhzan:health', ['--space' => 'TgFail'])->assertFailed();
});

it('verifies stored copies and flags missing ones', function () {
    $space = makeLocalSpace('VerifyMe', 10);
    $files = app(FileStoreService::class);
    $file = $files->store(streamOf('verify-bytes'), 'v.txt');

    $this->artisan('makhzan:verify')->assertSuccessful();
    $this->artisan('makhzan:verify', ['--space' => 'VerifyMe'])->assertSuccessful();
    $this->artisan('makhzan:verify', ['--space' => 'nope'])->assertFailed();

    // Delete the object behind the package's back.
    $driver = app(DriverFactory::class)->make($space);
    $driver->delete($file->locations()->first()->locator);

    $this->artisan('makhzan:verify')->assertFailed();
    expect($file->locations()->first()->verified_at)->not->toBeNull();
});

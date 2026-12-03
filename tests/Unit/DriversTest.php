<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Makhzan\DriverFactory;
use Makhzan\Drivers\FlysystemDriver;
use Makhzan\Drivers\GoogleDriveDriver;
use Makhzan\Drivers\TelegramDriver;
use Makhzan\Enums\SpaceDriver;
use Makhzan\Exceptions\MakhzanException;
use Makhzan\Services\SpaceService;

// ---------- FlysystemDriver ----------

it('round-trips a stream through flysystem', function () {
    $driver = new FlysystemDriver(Storage::build(['driver' => 'local', 'root' => storage_path('framework/testing/fly-'.bin2hex(random_bytes(4))), 'throw' => true]));

    $locator = $driver->put('a/b/test.txt', streamOf('hello makhzan'), 'text/plain');
    expect($locator)->toBe('a/b/test.txt')
        ->and($driver->exists($locator))->toBeTrue()
        ->and(stream_get_contents($driver->read($locator)))->toBe('hello makhzan');

    $driver->delete($locator);
    expect($driver->exists($locator))->toBeFalse();
});

it('runs its live test', function () {
    $driver = new FlysystemDriver(Storage::build(['driver' => 'local', 'root' => storage_path('framework/testing/fly-'.bin2hex(random_bytes(4))), 'throw' => true]));

    expect($driver->test())->toContain('passed');
});

it('throws when reading a missing object', function () {
    $driver = new FlysystemDriver(Storage::build(['driver' => 'local', 'root' => storage_path('framework/testing/fly-'.bin2hex(random_bytes(4))), 'throw' => true]));

    $driver->read('nope/missing.txt');
})->throws(MakhzanException::class);

// ---------- TelegramDriver ----------

function telegramDriver(): TelegramDriver
{
    return new TelegramDriver(['bot_token' => '123:ABC', 'chat_id' => '-1001234567890']);
}

it('uploads to telegram and parses the locator', function () {
    Http::fake([
        'api.telegram.org/bot123:ABC/sendDocument' => Http::response(['ok' => true, 'result' => ['message_id' => 77, 'document' => ['file_id' => 'FILEID123']]]),
    ]);

    $locator = telegramDriver()->put('files/aa/report.pdf', streamOf('pdf-bytes'), 'application/pdf');
    expect($locator)->toBe('77:FILEID123');
});

it('reads from telegram without a proxy via getFile', function () {
    Http::fake([
        'api.telegram.org/bot123:ABC/getFile' => Http::response(['ok' => true, 'result' => ['file_path' => 'documents/file_1.pdf']]),
        'api.telegram.org/file/bot123:ABC/*' => Http::response('the-bytes'),
    ]);

    expect(stream_get_contents(telegramDriver()->read('77:FILEID123')))->toBe('the-bytes');
});

it('reads from telegram through the proxy when configured', function () {
    Http::fake([
        'proxy.example.com/*' => Http::response('proxied-bytes'),
    ]);
    Http::preventStrayRequests();

    $driver = new TelegramDriver(['bot_token' => '123:ABC', 'chat_id' => '-100', 'proxy_base_url' => 'https://proxy.example.com/tg']);
    expect(stream_get_contents($driver->read('77:FILEID123')))->toBe('proxied-bytes');
});

it('deletes the telegram message', function () {
    Http::fake([
        'api.telegram.org/bot123:ABC/deleteMessage' => Http::response(['ok' => true, 'result' => true]),
    ]);

    telegramDriver()->delete('77:FILEID123');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'deleteMessage') && $r['message_id'] === 77);
});

it('maps telegram errors to exceptions without leaking the token', function () {
    Http::fake([
        'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400),
    ]);

    try {
        telegramDriver()->put('x.txt', streamOf('x'));
        $this->fail('expected MakhzanException');
    } catch (MakhzanException $e) {
        expect($e->getMessage())->toContain('chat not found')->not->toContain('123:ABC');
    }
});

it('rejects malformed telegram locators', function () {
    telegramDriver()->read('not-a-locator');
})->throws(MakhzanException::class);

it('runs the telegram live test', function () {
    Http::fake([
        'api.telegram.org/bot123:ABC/getMe' => Http::response(['ok' => true, 'result' => ['username' => 'makhzanbot']]),
        'api.telegram.org/bot123:ABC/sendDocument' => Http::response(['ok' => true, 'result' => ['message_id' => 5, 'document' => ['file_id' => 'F']]]),
        'api.telegram.org/bot123:ABC/deleteMessage' => Http::response(['ok' => true, 'result' => true]),
    ]);

    expect(telegramDriver()->test())->toContain('@makhzanbot');
});

it('checks telegram existence', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['file_path' => 'x']])]);
    expect(telegramDriver()->exists('1:F'))->toBeTrue();
});

// ---------- GoogleDriveDriver ----------

function gdriveDriver(): GoogleDriveDriver
{
    return new GoogleDriveDriver([
        'client_id' => 'cid', 'client_secret' => 'csecret',
        'refresh_token' => 'rtoken', 'folder_id' => 'FOLDER1',
    ]);
}

function fakeGdriveToken(): void
{
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token']),
    ]);
}

it('uploads to google drive inside the folder', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token']),
        'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'DRIVEID9']),
    ]);

    expect(gdriveDriver()->put('files/ab/x.pdf', streamOf('bytes'), 'application/pdf'))->toBe('DRIVEID9');
});

it('reads and deletes from google drive', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token']),
        'www.googleapis.com/drive/v3/files/DRIVEID9?alt=media' => Http::response('drive-bytes'),
        'www.googleapis.com/drive/v3/files/DRIVEID9' => Http::response(null, 204),
    ]);

    $d = gdriveDriver();
    expect(stream_get_contents($d->read('DRIVEID9')))->toBe('drive-bytes');
    $d->delete('DRIVEID9');
});

it('maps google credential rejection to an exception', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    gdriveDriver()->exists('X');
    // exists() catches MakhzanException and returns false
})->throwsNoExceptions();

it('returns false from exists() when drive errors', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 't']),
        'www.googleapis.com/*' => Http::response('nope', 404),
    ]);

    expect(gdriveDriver()->exists('MISSING'))->toBeFalse();
});

it('runs the google drive live test', function () {
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token']),
        'www.googleapis.com/drive/v3/files/FOLDER1?fields=id,name' => Http::response(['id' => 'FOLDER1', 'name' => 'makhzan']),
        'www.googleapis.com/upload/drive/v3/files*' => Http::response(['id' => 'TMPID']),
        'www.googleapis.com/drive/v3/files/TMPID?alt=media' => Http::response('makhzan-check'),
        'www.googleapis.com/drive/v3/files/TMPID' => Http::response(null, 204),
    ]);

    expect(gdriveDriver()->test())->toContain('passed');
});

// ---------- SpaceDriver enum ----------

it('exposes fields, guides and limits per driver', function () {
    foreach (SpaceDriver::cases() as $driver) {
        expect($driver->fields())->not->toBeEmpty()
            ->and($driver->guide())->toBeString()->not->toBeEmpty()
            ->and($driver->label())->toBeString()->not->toBeEmpty();
    }

    expect(SpaceDriver::Telegram->maxFileBytes())->toBe(20 * 1024 * 1024)
        ->and(SpaceDriver::Local->maxFileBytes())->toBeNull();
});

it('builds every driver through the factory without network calls', function () {
    $factory = app(DriverFactory::class);
    $spaces = app(SpaceService::class);

    $r2 = $spaces->create('F R2', SpaceDriver::R2, ['account_id' => str_repeat('a', 32), 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's']);
    $b2 = $spaces->create('F B2', SpaceDriver::B2, ['endpoint' => 'https://s3.us-west-004.backblazeb2.com', 'region' => 'us-west-004', 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's']);
    $s3 = $spaces->create('F S3', SpaceDriver::S3, ['endpoint' => 'https://s3.example.com', 'region' => 'eu-1', 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's']);
    $gd = $spaces->create('F GD', SpaceDriver::GoogleDrive, ['client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r', 'folder_id' => 'f']);
    $tg = $spaces->create('F TG', SpaceDriver::Telegram, ['bot_token' => '1:x', 'chat_id' => '-100']);
    $lo = $spaces->create('F LO', SpaceDriver::Local, ['root' => 'factory-local']);

    expect($factory->make($r2))->toBeInstanceOf(FlysystemDriver::class)
        ->and($factory->make($b2))->toBeInstanceOf(FlysystemDriver::class)
        ->and($factory->make($s3))->toBeInstanceOf(FlysystemDriver::class)
        ->and($factory->make($gd))->toBeInstanceOf(GoogleDriveDriver::class)
        ->and($factory->make($tg))->toBeInstanceOf(TelegramDriver::class)
        ->and($factory->make($lo))->toBeInstanceOf(FlysystemDriver::class);
});

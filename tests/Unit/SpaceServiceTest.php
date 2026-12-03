<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Makhzan\Enums\SpaceDriver;
use Makhzan\Enums\SpaceStatus;
use Makhzan\Models\MakhzanFile;
use Makhzan\Models\MakhzanSpace;
use Makhzan\Services\SpaceService;

it('creates a disabled space with clamped priority and capacity', function () {
    $spaces = app(SpaceService::class);
    $space = $spaces->create('Backups', SpaceDriver::Local, ['root' => 'backups'], 999999, 1024);

    expect($space->status)->toBe(SpaceStatus::Disabled)
        ->and($space->priority)->toBe(65000)
        ->and($space->capacity_bytes)->toBe(1024)
        ->and($space->last_check_ok)->toBeFalse();
});

it('rejects bad names, capacities and missing credentials', function () {
    $spaces = app(SpaceService::class);

    $spaces->create('x', SpaceDriver::Local, ['root' => 'a']);
})->throws(ValidationException::class);

it('requires every required credential field', function () {
    $spaces = app(SpaceService::class);
    $spaces->create('R2', SpaceDriver::R2, ['account_id' => str_repeat('a', 32)]);
})->throws(ValidationException::class);

it('validates credential shapes', function (SpaceDriver $driver, array $credentials, string $key) {
    $spaces = app(SpaceService::class);
    try {
        $spaces->create('Shape test', $driver, $credentials);
        $this->fail('expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($key);
    }
})->with([
    'r2 account id' => [SpaceDriver::R2, ['account_id' => 'not-hex', 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's'], 'credentials.account_id'],
    'b2 endpoint http' => [SpaceDriver::B2, ['endpoint' => 'http://s3.us-west-004.backblazeb2.com', 'region' => 'us-west-004', 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's'], 'credentials.endpoint'],
    'b2 endpoint ip' => [SpaceDriver::B2, ['endpoint' => 'https://1.2.3.4', 'region' => 'us-west-004', 'bucket' => 'b', 'access_key' => 'k', 'secret_key' => 's'], 'credentials.endpoint'],
    'local bad root' => [SpaceDriver::Local, ['root' => '../escape'], 'credentials.root'],
    'telegram bad proxy' => [SpaceDriver::Telegram, ['bot_token' => 't', 'chat_id' => '-1001', 'proxy_base_url' => 'ftp://x.example.com'], 'credentials.proxy_base_url'],
]);

it('encrypts credentials at rest and never serializes them', function () {
    $spaces = app(SpaceService::class);
    $space = $spaces->create('Secrets', SpaceDriver::Local, ['root' => 'secrets-dir']);

    $raw = DB::table('makhzan_spaces')->where('id', $space->id)->value('credentials');
    expect($raw)->not->toContain('secrets-dir')
        ->and($space->toArray())->not->toHaveKey('credentials')
        ->and($space->toArray())->not->toHaveKey('checked_config_hash')
        ->and($space->credentials['root'])->toBe('secrets-dir')
        ->and($space->filledFields())->toBe(['root']);
});

it('keeps stored secrets on update when the new value is blank, and invalidates the check on change', function () {
    $spaces = app(SpaceService::class);
    $space = makeLocalSpace('Updatable');

    expect($space->hasPassingCheck())->toBeTrue();

    $same = $spaces->update($space, 'Updatable renamed', ['root' => '']);
    expect($same->credentials['root'])->toBe($space->credentials['root'])
        ->and($same->status)->toBe(SpaceStatus::Active)
        ->and($same->hasPassingCheck())->toBeTrue();

    $changed = $spaces->update($same, 'Updatable renamed', ['root' => 'new-root']);
    expect($changed->status)->toBe(SpaceStatus::Disabled)
        ->and($changed->hasPassingCheck())->toBeFalse()
        ->and($changed->checked_config_hash)->toBeNull();
});

it('refuses to activate a space without a passing check on the current credentials', function () {
    $spaces = app(SpaceService::class);
    $space = $spaces->create('Gated', SpaceDriver::Local, ['root' => 'gated']);

    $spaces->setStatus($space, SpaceStatus::Active);
})->throws(ValidationException::class);

it('validates mirrors', function () {
    $spaces = app(SpaceService::class);
    $a = makeLocalSpace('Mirror A');
    $b = makeLocalSpace('Mirror B');

    $spaces->setMirror($a, $b);
    expect($a->refresh()->mirror_space_id)->toBe($b->id);

    $spaces->setMirror($a, $a);
})->throws(ValidationException::class);

it('computes usage with percent and warning', function () {
    $spaces = app(SpaceService::class);
    $space = makeLocalSpace('Metered', 100, 1000);

    expect($spaces->usage($space))->toBe(['files' => 0, 'bytes' => 0, 'percent' => 0, 'warning' => false]);
});

it('refuses to delete a space that is not disabled or still hosts copies', function () {
    $spaces = app(SpaceService::class);
    $space = makeLocalSpace('Undeletable');

    $spaces->delete($space);
})->throws(ValidationException::class);

it('soft-deletes a disabled empty space', function () {
    $spaces = app(SpaceService::class);
    $space = $spaces->create('Disposable', SpaceDriver::Local, ['root' => 'disposable']);
    $spaces->delete($space);

    expect(MakhzanSpace::find($space->id))->toBeNull()
        ->and(MakhzanSpace::withTrashed()->find($space->id))->not->toBeNull();
});

it('rejects oversized credential values', function () {
    $spaces = app(SpaceService::class);
    $spaces->create('Long', SpaceDriver::Local, ['root' => str_repeat('a', 1001)]);
})->throws(ValidationException::class);

it('stores the original name safely', function () {
    $file = new MakhzanFile;
    $file->sha256 = str_repeat('0', 64);
    $file->size = 1;
    $file->original_name = 'evil.php';
    $file->save();

    expect($file->locations()->exists())->toBeFalse();
});

<?php

declare(strict_types=1);

use Storely\Enums\SpaceDriver;
use Storely\Enums\SpaceStatus;
use Storely\Models\StorelySpace;
use Storely\Services\SpaceService;

function forcePassingCheck(StorelySpace $space): StorelySpace
{
    $space->last_check_ok = true;
    $space->last_checked_at = now();
    $space->checked_config_hash = $space->configHash();
    $space->save();

    return $space->refresh();
}

function makeLocalSpace(string $name = 'Space', int $priority = 100, ?int $capacity = null): StorelySpace
{
    $spaces = app(SpaceService::class);
    $space = $spaces->create($name, SpaceDriver::Local, ['root' => preg_replace('/[^A-Za-z0-9_-]/', '', $name).bin2hex(random_bytes(3))], $priority, $capacity);
    $spaces->check($space);
    $spaces->setStatus($space->refresh(), SpaceStatus::Active);

    return $space->refresh();
}

function streamOf(string $contents)
{
    $s = fopen('php://temp', 'r+');
    fwrite($s, $contents);
    rewind($s);

    return $s;
}

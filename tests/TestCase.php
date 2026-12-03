<?php

declare(strict_types=1);

namespace Makhzan\Tests;

use Makhzan\Facades\Makhzan;
use Makhzan\MakhzanServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [MakhzanServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Makhzan' => Makhzan::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('makhzan-test-key', 2)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('makhzan.local_root', 'framework/testing/makhzan');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}

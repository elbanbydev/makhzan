<?php

declare(strict_types=1);

namespace Storely\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Storely\Facades\Storely;
use Storely\StorelyServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [StorelyServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Storely' => Storely::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('storely-test-key', 2)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('storely.local_root', 'framework/testing/storely');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
    }
}

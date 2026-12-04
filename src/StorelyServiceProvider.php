<?php

declare(strict_types=1);

namespace Storely;

use Illuminate\Support\ServiceProvider;
use Storely\Console\GcCommand;
use Storely\Console\HealthCheckCommand;
use Storely\Console\PruneCommand;
use Storely\Console\ReplicateCommand;
use Storely\Console\UsageCommand;
use Storely\Console\VerifyCommand;

class StorelyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/storely.php', 'storely');

        $this->app->singleton(DriverFactory::class);
        $this->app->singleton(Storely::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/storely.php' => config_path('storely.php'),
            ], 'storely-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'storely-migrations');

            $this->commands([
                GcCommand::class,
                HealthCheckCommand::class,
                PruneCommand::class,
                ReplicateCommand::class,
                UsageCommand::class,
                VerifyCommand::class,
            ]);
        }
    }
}

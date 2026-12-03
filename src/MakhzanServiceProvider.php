<?php

declare(strict_types=1);

namespace Makhzan;

use Illuminate\Support\ServiceProvider;
use Makhzan\Console\GcCommand;
use Makhzan\Console\HealthCheckCommand;
use Makhzan\Console\PruneCommand;
use Makhzan\Console\ReplicateCommand;
use Makhzan\Console\UsageCommand;
use Makhzan\Console\VerifyCommand;

class MakhzanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/makhzan.php', 'makhzan');

        $this->app->singleton(DriverFactory::class);
        $this->app->singleton(Makhzan::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/makhzan.php' => config_path('makhzan.php'),
            ], 'makhzan-config');

            $this->publishes([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'makhzan-migrations');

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

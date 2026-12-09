<?php

namespace OmEpsilon\Platform;

use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/credentials.php', 'credentials');
        $this->mergeConfigFrom(__DIR__.'/../config/workspace.php', 'workspace');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'platform');
        if ($this->app->runningInConsole() && config('platform.surface') !== 'website') { // database commands run on the backend only
            $this->commands([Console\SendReminders::class, Console\ExpireReservations::class, Console\DemoConsultation::class, Console\DemoData::class, Console\SeedSamplePlans::class,Console\SeedSampleTemplates::class, Console\DemoPractice::class, Console\RecordBackup::class, Console\HealthCheck::class, Console\ImportFormats::class]);
        }
    }
}

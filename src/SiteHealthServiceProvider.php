<?php

namespace AaronLumsden\SiteHealth;

use AaronLumsden\SiteHealth\Http\HealthController;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Spatie\Health\Checks\Check;
use Spatie\Health\Health;
use Spatie\Health\Jobs\HealthQueueJob;
use Spatie\Health\ResultStores\InMemoryHealthResultStore;

class SiteHealthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/site-health.php', 'site-health');
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../config/site-health.php' => config_path('site-health.php')], 'site-health-config');

        $this->quietenSpatieDefaults();
        $this->keepHeartbeatOutOfTenancy();

        // Register after every other provider has booted, so an app that
        // registers its own Spatie checks keeps them and we only add the rest.
        $this->app->booted(function () {
            $health = $this->app->make(Health::class);
            $existing = $health->registeredChecks()->map(fn (Check $c) => $c->getName())->all();

            $health->checks(array_values(array_filter(
                $this->app->make(CheckPicker::class)->pick(),
                fn (Check $c) => ! in_array($c->getName(), $existing, true),
            )));
        });

        Route::get(config('site-health.path', '/health'), HealthController::class)->name('site-health');

        if ($this->app->runningInConsole()) {
            $this->commands([HeartbeatCommand::class]);

            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('site-health:heartbeat')->everyMinute();
            });
        }
    }

    /**
     * spatie/laravel-multitenancy makes every job tenant-aware by default,
     * which rejects the heartbeat job (it belongs to no tenant).
     */
    private function keepHeartbeatOutOfTenancy(): void
    {
        if (! config()->has('multitenancy')) {
            return;
        }

        $jobs = (array) config('multitenancy.not_tenant_aware_jobs', []);

        if (! in_array(HealthQueueJob::class, $jobs, true)) {
            $jobs[] = HealthQueueJob::class;
            config(['multitenancy.not_tenant_aware_jobs' => $jobs]);
        }
    }

    /**
     * Spatie's defaults email failures and store results in a table this
     * package never migrates. The outside monitor does the alerting, so
     * switch both off unless the app has published its own health config.
     */
    private function quietenSpatieDefaults(): void
    {
        if (file_exists(config_path('health.php'))) {
            return;
        }

        config([
            'health.notifications.enabled' => false,
            'health.result_stores' => [InMemoryHealthResultStore::class],
        ]);
    }
}

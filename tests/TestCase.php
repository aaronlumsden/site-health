<?php

namespace AaronLumsden\SiteHealth\Tests;

use AaronLumsden\SiteHealth\SiteHealthServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Health\HealthServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [HealthServiceProvider::class, SiteHealthServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'database');
        $app['config']->set('site-health.token', 'secret-token');
    }
}

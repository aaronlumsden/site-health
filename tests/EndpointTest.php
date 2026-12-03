<?php

use AaronLumsden\SiteHealth\HeartbeatCommand;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Spatie\Health\Jobs\HealthQueueJob;

it('hides the endpoint without the right token', function () {
    $this->getJson('/health')->assertNotFound();
    $this->getJson('/health', ['Authorization' => 'Bearer wrong'])->assertNotFound();
});

it('hides the endpoint when no token is configured', function () {
    config(['site-health.token' => null]);

    $this->getJson('/health', ['Authorization' => 'Bearer '])->assertNotFound();
});

it('reports every check with its status', function () {
    $response = $this->getJson('/health', ['Authorization' => 'Bearer secret-token']);

    $response->assertJsonStructure([
        'status', 'app', 'environment', 'checked_at',
        'checks' => [['name', 'label', 'status', 'summary', 'message', 'meta', 'ms']],
    ]);

    $checks = collect($response->json('checks'))->keyBy('name');
    expect($checks['Database']['status'])->toBe('ok');
    expect($checks['Cache']['status'])->toBe('ok');
});

it('fails with 503 when the scheduler and queue have never run', function () {
    $this->getJson('/health', ['Authorization' => 'Bearer secret-token'])
        ->assertStatus(503)
        ->assertJsonPath('status', 'failed');
});

it('is healthy once the heartbeats have run', function () {
    config(['queue.default' => 'sync']);
    config(['site-health.except' => ['Disk']]); // the test machine's disk is not ours to judge
    app(\Spatie\Health\Health::class)->clearChecks()->checks(app(\AaronLumsden\SiteHealth\CheckPicker::class)->pick());

    Artisan::call('site-health:heartbeat');

    $this->getJson('/health', ['Authorization' => 'Bearer secret-token'])
        ->assertOk()
        ->assertJsonPath('status', 'ok');
});

it('caches the result briefly', function () {
    $first = $this->getJson('/health', ['Authorization' => 'Bearer secret-token'])->json('checked_at');
    $this->travel(5)->seconds();
    $second = $this->getJson('/health', ['Authorization' => 'Bearer secret-token'])->json('checked_at');
    $this->travel(30)->seconds();
    $third = $this->getJson('/health', ['Authorization' => 'Bearer secret-token'])->json('checked_at');

    expect($second)->toBe($first)->and($third)->not->toBe($first);
});

it('does not pile up heartbeat jobs when no worker is running', function () {
    Queue::fake();

    Artisan::call('site-health:heartbeat');
    $this->travel(1)->minutes();
    Artisan::call('site-health:heartbeat');
    $this->travel(1)->minutes();
    Artisan::call('site-health:heartbeat');

    Queue::assertPushed(HealthQueueJob::class, 1);

    $this->travel(16)->minutes();
    Artisan::call('site-health:heartbeat');

    Queue::assertPushed(HealthQueueJob::class, 2);
});

it('sends the next heartbeat job as soon as the last one ran', function () {
    Queue::fake();

    Artisan::call('site-health:heartbeat');
    cache()->forever('health:checks:queue:latestHeartbeatAt.default', now()->addSecond()->timestamp);
    $this->travel(1)->minutes();
    Artisan::call('site-health:heartbeat');

    Queue::assertPushed(HealthQueueJob::class, 2);
});

it('schedules the heartbeat every minute', function () {
    $events = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
        ->filter(fn ($e) => str_contains($e->command ?? '', 'site-health:heartbeat'));

    expect($events)->toHaveCount(1)
        ->and($events->first()->expression)->toBe('* * * * *');
});

it('turns off spatie mail notifications and the database result store', function () {
    expect(config('health.notifications.enabled'))->toBeFalse()
        ->and(config('health.result_stores'))->toBe([\Spatie\Health\ResultStores\InMemoryHealthResultStore::class]);
});

it('keeps check meta intact when served from the cache', function () {
    config(['cache.serializable_classes' => false]);

    $this->getJson('/health', ['Authorization' => 'Bearer secret-token']);
    $cached = $this->getJson('/health', ['Authorization' => 'Bearer secret-token']);

    $queue = collect($cached->json('checks'))->firstWhere('name', 'Queue');
    expect($queue['meta'])->toBe(['The `default` queue did not run yet.']);
});

it('marks the heartbeat job as not tenant aware when multitenancy is installed', function () {
    config(['multitenancy' => ['not_tenant_aware_jobs' => []]]);

    (new \AaronLumsden\SiteHealth\SiteHealthServiceProvider(app()))->boot();

    expect(config('multitenancy.not_tenant_aware_jobs'))->toContain(HealthQueueJob::class);
});

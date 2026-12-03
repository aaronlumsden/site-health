<?php

use AaronLumsden\SiteHealth\CheckPicker;
use Spatie\Health\Checks\Check;

function pickedNames(array $config = []): array
{
    config($config);

    return array_map(fn (Check $c) => $c->getName(), app(CheckPicker::class)->pick());
}

it('always checks the database, cache, disk and scheduler', function () {
    expect(pickedNames(['queue.default' => 'sync']))
        ->toBe(['Database', 'Cache', 'Disk', 'Schedule']);
});

it('checks the queue unless it is sync', function () {
    expect(pickedNames(['queue.default' => 'database']))->toContain('Queue');
    expect(pickedNames(['queue.default' => 'sync']))->not->toContain('Queue');
});

it('checks redis when the cache, queue or session uses it', function () {
    expect(pickedNames())->not->toContain('Redis');
    expect(pickedNames(['cache.default' => 'redis']))->toContain('Redis');
    expect(pickedNames(['queue.default' => 'redis']))->toContain('Redis');
    expect(pickedNames(['session.driver' => 'redis']))->toContain('Redis');
});

it('checks meilisearch when scout uses it', function () {
    expect(pickedNames(['scout.driver' => 'meilisearch', 'scout.meilisearch.host' => 'http://127.0.0.1:7700']))
        ->toContain('Meilisearch');
    expect(pickedNames(['scout.driver' => 'database']))->not->toContain('Meilisearch');
});

it('checks reverb only when it is the broadcaster', function () {
    $reverb = [
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => ['driver' => 'reverb', 'key' => 'k', 'secret' => 's', 'app_id' => '1', 'options' => ['host' => 'localhost']],
    ];

    expect(pickedNames($reverb))->toContain('Reverb');
    expect(pickedNames(['broadcasting.default' => 'log']))->not->toContain('Reverb');
});

it('checks debug mode in production only', function () {
    expect(pickedNames(['app.env' => 'production']))->toContain('DebugMode');
    expect(pickedNames(['app.env' => 'local']))->not->toContain('DebugMode');
});

it('leaves out checks listed in except', function () {
    expect(pickedNames(['site-health.except' => ['queue', 'Disk']]))
        ->not->toContain('Queue')
        ->not->toContain('Disk');
});

it('reads except from HEALTH_EXCEPT', function () {
    putenv('HEALTH_EXCEPT=Queue, Schedule');
    $config = require __DIR__.'/../config/site-health.php';
    putenv('HEALTH_EXCEPT');

    expect($config['except'])->toBe(['Queue', 'Schedule']);
});

it('reads disk usage without shelling out', function () {
    $result = (new \AaronLumsden\SiteHealth\DiskSpaceCheck)->path(sys_get_temp_dir())->run();

    expect($result->getShortSummary())->toMatch('/^\d+%$/');
});

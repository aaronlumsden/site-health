<?php

namespace AaronLumsden\SiteHealth;

use Illuminate\Contracts\Config\Repository;
use Pusher\Pusher;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\CacheCheck;
use Spatie\Health\Checks\Checks\DatabaseCheck;
use Spatie\Health\Checks\Checks\DebugModeCheck;
use Spatie\Health\Checks\Checks\HorizonCheck;
use Spatie\Health\Checks\Checks\MeilisearchCheck;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\RedisCheck;
use Spatie\Health\Checks\Checks\ReverbCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Checks\Checks\UsedDiskSpaceCheck;

/**
 * Chooses the checks an app needs from its own configuration, so the same
 * package works unchanged in every app.
 */
class CheckPicker
{
    public function __construct(private Repository $config) {}

    /** @return array<int, Check> */
    public function pick(): array
    {
        $checks = [
            DatabaseCheck::new()->connectionName((string) $this->config->get('database.default')),
            CacheCheck::new(),
            UsedDiskSpaceCheck::new()
                ->filesystemName(base_path())
                ->warnWhenUsedSpaceIsAbovePercentage((int) $this->config->get('site-health.disk.warn_above_percent', 80))
                ->failWhenUsedSpaceIsAbovePercentage((int) $this->config->get('site-health.disk.fail_above_percent', 90))
                ->label('Disk'),
            ScheduleCheck::new()->heartbeatMaxAgeInMinutes(2)->label('Scheduler'),
        ];

        if ($this->usesRedis()) {
            $checks[] = RedisCheck::new();
        }

        if ($this->config->get('queue.default') !== 'sync' && $this->config->get('queue.default') !== null) {
            $checks[] = QueueCheck::new()
                ->failWhenHealthJobTakesLongerThanMinutes((int) $this->config->get('site-health.queue_max_minutes', 5));
        }

        if (class_exists(\Laravel\Horizon\Horizon::class)) {
            $checks[] = HorizonCheck::new();
        }

        if ($this->config->get('scout.driver') === 'meilisearch' && $this->config->get('scout.meilisearch.host')) {
            $checks[] = MeilisearchCheck::new()
                ->url(rtrim((string) $this->config->get('scout.meilisearch.host'), '/').'/health');
        }

        if ($this->usesReverb()) {
            $checks[] = ReverbCheck::new()->timeout(2);
        }

        if ($this->config->get('app.env') === 'production') {
            $checks[] = DebugModeCheck::new()->label('Debug mode');
        }

        $except = array_map('strtolower', (array) $this->config->get('site-health.except', []));

        return array_values(array_filter(
            $checks,
            fn (Check $check) => ! in_array(strtolower($check->getName()), $except, true),
        ));
    }

    private function usesRedis(): bool
    {
        $stores = [
            $this->config->get('cache.stores.'.$this->config->get('cache.default').'.driver'),
            $this->config->get('queue.connections.'.$this->config->get('queue.default').'.driver'),
            $this->config->get('session.driver'),
            $this->config->get('broadcasting.connections.'.$this->config->get('broadcasting.default').'.driver'),
        ];

        return in_array('redis', $stores, true) || class_exists(\Laravel\Horizon\Horizon::class);
    }

    private function usesReverb(): bool
    {
        $default = $this->config->get('broadcasting.default');

        return $default === 'reverb'
            && $this->config->get("broadcasting.connections.{$default}.driver") === 'reverb'
            && class_exists(Pusher::class);
    }
}

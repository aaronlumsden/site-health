<?php

namespace AaronLumsden\SiteHealth;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Checks\QueueCheck;
use Spatie\Health\Checks\Checks\ScheduleCheck;
use Spatie\Health\Health;
use Spatie\Health\Jobs\HealthQueueJob;

/**
 * Runs every minute from the scheduler: proves the scheduler is running and
 * sends a tiny job through the queue to prove a worker is processing it.
 *
 * If no worker is running, it only sends another job every 15 minutes, so
 * a dead queue doesn't fill up with heartbeat jobs.
 */
class HeartbeatCommand extends Command
{
    protected $signature = 'site-health:heartbeat';

    protected $description = 'Record the scheduler heartbeat and send a queue heartbeat job.';

    public const DISPATCHED_KEY = 'site-health:queue-dispatched-at';

    public function handle(Health $health): int
    {
        if ($health->registeredChecks()->contains(fn (Check $c) => $c instanceof ScheduleCheck)) {
            Artisan::call('health:schedule-check-heartbeat');
        }

        $health->registeredChecks()
            ->filter(fn (Check $c) => $c instanceof QueueCheck)
            ->each(function (QueueCheck $check) {
                $store = cache()->store($check->getCacheStoreName());

                foreach ($check->getQueues() as $queue) {
                    $key = self::DISPATCHED_KEY.'.'.$queue;
                    $dispatchedAt = (int) $store->get($key, 0);
                    $heartbeatAt = (int) $store->get($check->getHeartbeatCacheKey($queue), 0);

                    $lastJobRan = $heartbeatAt >= $dispatchedAt;
                    $longAgo = $dispatchedAt < now()->subMinutes(15)->timestamp;

                    if ($lastJobRan || $longAgo) {
                        HealthQueueJob::dispatch($check)->onQueue($queue);
                        $store->forever($key, now()->timestamp);
                    }
                }
            });

        return self::SUCCESS;
    }
}

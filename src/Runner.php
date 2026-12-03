<?php

namespace AaronLumsden\SiteHealth;

use Illuminate\Support\Collection;
use Spatie\Health\Checks\Check;
use Spatie\Health\Checks\Result;
use Spatie\Health\Enums\Status;
use Spatie\Health\Health;
use Throwable;

/**
 * Runs every registered check now and turns the results into the JSON the
 * monitor reads.
 */
class Runner
{
    public function __construct(private Health $health) {}

    /** @return array{status: string, app: string, environment: string, checked_at: string, checks: array<int, array<string, mixed>>} */
    public function run(): array
    {
        $checks = $this->health->registeredChecks()
            ->filter(fn (Check $check) => $check->shouldRun())
            ->map(fn (Check $check) => $this->runOne($check))
            ->values();

        return [
            'status' => self::overall($checks),
            'app' => (string) config('app.name'),
            'environment' => (string) config('app.env'),
            'checked_at' => now()->toIso8601String(),
            'checks' => $checks->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function runOne(Check $check): array
    {
        $started = hrtime(true);

        try {
            $result = $check->run();
        } catch (Throwable $e) {
            report($e);
            $result = $check->markAsCrashed()->failed('The check crashed: '.class_basename($e));
        }

        return [
            'name' => $check->getName(),
            'label' => $check->getLabel(),
            'status' => self::statusOf($result),
            'summary' => $result->getShortSummary(),
            'message' => $result->getNotificationMessage(),
            'meta' => (object) $result->meta,
            'ms' => (int) round((hrtime(true) - $started) / 1e6),
        ];
    }

    private static function statusOf(Result $result): string
    {
        return match ((string) $result->status->value) {
            'ok' => 'ok',
            'warning' => 'warning',
            'skipped' => 'skipped',
            default => 'failed',
        };
    }

    /** @param Collection<int, array<string, mixed>> $checks */
    public static function overall(Collection $checks): string
    {
        $statuses = $checks->pluck('status');

        return match (true) {
            $statuses->contains('failed') => 'failed',
            $statuses->contains('warning') => 'warning',
            default => 'ok',
        };
    }
}

<?php

namespace AaronLumsden\SiteHealth\Http;

use AaronLumsden\SiteHealth\Runner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HealthController
{
    public const CACHE_KEY = 'site-health:result';

    public function __invoke(Request $request, Runner $runner): JsonResponse
    {
        $token = (string) config('site-health.token');
        $given = (string) $request->bearerToken();

        if ($token === '' || $given === '' || ! hash_equals($token, $given)) {
            abort(404);
        }

        $payload = $this->cached($runner);

        return response()
            ->json($payload, $payload['status'] === 'failed' ? 503 : 200)
            ->header('Cache-Control', 'no-store');
    }

    /** @return array<string, mixed> */
    private function cached(Runner $runner): array
    {
        $seconds = (int) config('site-health.cache_seconds', 20);

        if ($seconds <= 0) {
            return $runner->run();
        }

        try {
            return Cache::remember(self::CACHE_KEY, $seconds, fn () => $runner->run());
        } catch (Throwable) {
            // The cache itself is down: still answer, and the Cache check says why.
            return $runner->run();
        }
    }
}

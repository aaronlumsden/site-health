<?php

namespace AaronLumsden\SiteHealth\Http;

use AaronLumsden\SiteHealth\Runner;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HealthController
{
    public const CACHE_KEY = 'site-health:result';

    public function __invoke(Request $request, Runner $runner): Response
    {
        $token = (string) config('site-health.token');
        $given = (string) $request->bearerToken();

        if ($token === '' || $given === '' || ! hash_equals($token, $given)) {
            abort(404);
        }

        $json = $this->cached($runner);
        $failed = (json_decode($json, true)['status'] ?? 'failed') === 'failed';

        return response($json, $failed ? 503 : 200)
            ->header('Content-Type', 'application/json')
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Cached as a JSON string: newer Laravel refuses to unserialize objects
     * from the cache, which would mangle each check's meta.
     */
    private function cached(Runner $runner): string
    {
        $seconds = (int) config('site-health.cache_seconds', 20);
        $fresh = fn () => json_encode($runner->run(), JSON_UNESCAPED_SLASHES);

        if ($seconds <= 0) {
            return $fresh();
        }

        try {
            return Cache::remember(self::CACHE_KEY, $seconds, $fresh);
        } catch (Throwable) {
            // The cache itself is down: still answer, and the Cache check says why.
            return $fresh();
        }
    }
}

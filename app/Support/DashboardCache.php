<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Throwable;

class DashboardCache
{
    private const VERSION_KEY = 'fw_dashboard_cache_version';

    public static function version(): int
    {
        try {
            return (int) Cache::get(self::VERSION_KEY, 1);
        } catch (Throwable) {
            return 1;
        }
    }

    public static function invalidate(): void
    {
        try {
            Cache::put(self::VERSION_KEY, self::version() + 1, now()->addDays(7));
        } catch (Throwable) {
            // Never fail a write operation if cache backend is temporarily unavailable.
        }
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function remember(string $key, int $ttlSeconds, Closure $callback): mixed
    {
        $versionedKey = sprintf('fw_dash_v%d_%s', self::version(), $key);

        try {
            return Cache::remember($versionedKey, now()->addSeconds($ttlSeconds), $callback);
        } catch (Throwable) {
            return $callback();
        }
    }
}

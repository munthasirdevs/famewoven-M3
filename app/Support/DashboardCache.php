<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;
use Throwable;

class DashboardCache
{
    private const VERSION_KEY = 'fw_dashboard_cache_version';

    private static function store(): Repository
    {
        return Cache::store(config('performance.dashboard_cache_store') ?: null);
    }

    public static function version(): int
    {
        try {
            return (int) self::store()->get(self::VERSION_KEY, 1);
        } catch (Throwable) {
            return 1;
        }
    }

    public static function invalidate(): void
    {
        try {
            $store = self::store();
            $store->add(self::VERSION_KEY, 1, now()->addDays(7));
            $store->increment(self::VERSION_KEY);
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
            $store = self::store();
            $cached = $store->get($versionedKey);
        } catch (Throwable) {
            return $callback();
        }
        if ($cached !== null) {
            return $cached;
        }

        $value = $callback();
        try {
            $store->put($versionedKey, $value, $ttlSeconds);
        } catch (Throwable) {
            // A cache write failure does not require recomputing the value.
        }

        return $value;
    }
}

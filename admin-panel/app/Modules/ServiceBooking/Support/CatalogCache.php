<?php

namespace App\Modules\ServiceBooking\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Cache for the public catalog. Works on any cache driver (no tags needed): every key carries a version number, and
 * any catalog change bumps it, so stale entries are simply never read again and expire on their own.
 */
final class CatalogCache
{
    private const VERSION_KEY = 'service_catalog:version';

    public static function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 1);
    }

    public static function bump(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /** @template T @param callable():T $build @return T */
    public static function remember(string $key, int $seconds, callable $build): mixed
    {
        return Cache::remember('service_catalog:v' . self::version() . ':' . $key, $seconds, $build);
    }
}

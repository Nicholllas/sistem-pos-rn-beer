<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;

class DashboardCache
{
    public const KEY_DAILY_AGGREGATES = 'dashboard:daily_aggregates';

    public const KEY_TRAFFIC_7D = 'dashboard:traffic_7d';

    public const KEY_TRAFFIC_14D = 'dashboard:traffic_14d';

    public const KEY_TRAFFIC_30D = 'dashboard:traffic_30d';

    public const KEY_PRICING_SUMMARY = 'analytics:pricing_summary';

    /**
     * Static key registry to keep file-cache inode usage bounded on shared hosting.
     *
     * @var array<int, string>
     */
    public const STATIC_KEYS = [
        self::KEY_DAILY_AGGREGATES,
        self::KEY_TRAFFIC_7D,
        self::KEY_TRAFFIC_14D,
        self::KEY_TRAFFIC_30D,
        self::KEY_PRICING_SUMMARY,
    ];

    /**
     * Resolve cached data for the current calendar date using a fixed static key.
     *
     * @template TValue
     *
     * @param  Closure(): TValue  $resolver
     * @return TValue
     */
    public static function rememberForToday(string $key, int $ttlSeconds, Closure $resolver): mixed
    {
        $today = now()->toDateString();
        $cached = Cache::get($key);

        if (is_array($cached) && ($cached['date'] ?? null) === $today && array_key_exists('payload', $cached)) {
            return $cached['payload'];
        }

        $payload = $resolver();

        Cache::put($key, [
            'date' => $today,
            'payload' => $payload,
        ], $ttlSeconds);

        return $payload;
    }

    /**
     * Resolve static cache key for preset dashboard traffic periods, or null for custom date ranges.
     */
    public static function trafficKeyForPeriod(string $period): ?string
    {
        return match ($period) {
            '7d' => self::KEY_TRAFFIC_7D,
            '14d' => self::KEY_TRAFFIC_14D,
            '30d' => self::KEY_TRAFFIC_30D,
            default => null,
        };
    }

    /**
     * Invalidate all static dashboard & pricing analytics cache entries.
     */
    public static function flush(): void
    {
        foreach (self::STATIC_KEYS as $key) {
            Cache::forget($key);
        }
    }
}

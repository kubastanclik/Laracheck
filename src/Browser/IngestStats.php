<?php

namespace Phpguard\Laracheck\Browser;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Counts browser payloads the ingest endpoint turned away (rate limit, too large, malformed...), in
 * 10-minute buckets of the cache, so the dashboard can say when sessions or errors are being lost.
 */
class IngestStats
{
    public const REASONS = ['rate_limit', 'too_large', 'bad_request', 'invalid', 'error'];

    private const BUCKET_SECONDS = 600;

    public static function rejected(string $reason): void
    {
        try {
            $key = self::key($reason, intdiv(time(), self::BUCKET_SECONDS));
            Cache::add($key, 0, now()->addSeconds(self::BUCKET_SECONDS * 8));
            Cache::increment($key);
        } catch (Throwable) {
            // counting must never cost the request
        }
    }

    /** @return array<string, int> reason => payloads rejected in the last hour (only reasons that happened) */
    public static function rejectedLastHour(): array
    {
        $now = intdiv(time(), self::BUCKET_SECONDS);
        $counts = [];
        foreach (self::REASONS as $reason) {
            $total = 0;
            for ($bucket = $now - 5; $bucket <= $now; $bucket++) {
                $total += (int) Cache::get(self::key($reason, $bucket), 0);
            }
            if ($total > 0) {
                $counts[$reason] = $total;
            }
        }

        return $counts;
    }

    private static function key(string $reason, int $bucket): string
    {
        return "laracheck:ingest-rejected:{$reason}:{$bucket}";
    }
}

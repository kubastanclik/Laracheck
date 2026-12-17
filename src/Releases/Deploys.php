<?php

namespace Phpguard\Laracheck\Releases;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Period;

/**
 * Deploys: recorded by php artisan laracheck:deploy, or automatically the first time events arrive with
 * a release (LARACHECK_RELEASE) laracheck has not seen yet.
 */
class Deploys
{
    public static function record(string $release, ?string $environment, ?string $url = null, ?string $notes = null, ?CarbonImmutable $at = null): void
    {
        $at ??= CarbonImmutable::now();
        $values = array_filter(['url' => $url, 'notes' => $notes], fn ($v) => $v !== null && $v !== '');

        $existing = Db::table('deploys')->where('release', $release)->where('environment', $environment);
        if ($existing->exists()) {
            $existing->update($values + ['deployed_at' => $at->format('Y-m-d H:i:s.v')]);
        } else {
            Db::table('deploys')->insertOrIgnore($values + [
                'release' => mb_substr($release, 0, 128),
                'environment' => $environment,
                'deployed_at' => $at->format('Y-m-d H:i:s.v'),
            ]);
        }
        Cache::forever(self::key($release, $environment), true);
    }

    /** Called for every stored batch: one cache read, a database write only for an unknown release. */
    public static function seen(string $release, ?string $environment, string $firstEventAt): void
    {
        if (Cache::get(self::key($release, $environment))) {
            return;
        }

        Db::table('deploys')->insertOrIgnore([
            'release' => mb_substr($release, 0, 128),
            'environment' => $environment,
            'deployed_at' => $firstEventAt,
        ]);
        Cache::forever(self::key($release, $environment), true);
    }

    /**
     * Deploys within a chart's buckets (wall-clock epochs, see Stats), as bucket key => releases.
     *
     * @return array<int, list<string>>
     */
    public static function markers(int $firstBucket, int $lastBucket, int $bucketSeconds): array
    {
        try {
            $since = CarbonImmutable::createFromTimestamp($firstBucket, 'UTC')->format('Y-m-d H:i:s');
            $markers = [];
            foreach (Db::table('deploys')->where('deployed_at', '>=', $since)->orderBy('deployed_at')->get(['release', 'deployed_at']) as $deploy) {
                $at = Period::wallClock(CarbonImmutable::parse($deploy->deployed_at));
                $bucket = intdiv($at, $bucketSeconds) * $bucketSeconds;
                if ($bucket <= $lastBucket && ! in_array($deploy->release, $markers[$bucket] ?? [], true)) {
                    $markers[$bucket][] = $deploy->release;
                }
            }

            return $markers;
        } catch (\Throwable) {
            return [];
        }
    }

    private static function key(string $release, ?string $environment): string
    {
        return 'laracheck:deploy:'.md5($release.'|'.$environment);
    }
}

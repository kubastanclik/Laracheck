<?php

namespace Phpguard\Laracheck\Support;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * The time range selected in the dashboard (?period=1h|24h|7d|14d|30d).
 */
class Period
{
    public const OPTIONS = [
        '1h' => ['label' => '1 godz.', 'minutes' => 60, 'bucket' => 60],
        '24h' => ['label' => '24 godz.', 'minutes' => 1440, 'bucket' => 3600],
        '7d' => ['label' => '7 dni', 'minutes' => 10080, 'bucket' => 21600],
        '14d' => ['label' => '14 dni', 'minutes' => 20160, 'bucket' => 43200],
        '30d' => ['label' => '30 dni', 'minutes' => 43200, 'bucket' => 86400],
    ];

    public function __construct(public string $key, public CarbonImmutable $since, public int $bucketSeconds) {}

    public static function fromRequest(Request $request): self
    {
        return self::fromKey((string) $request->query('period'));
    }

    public static function fromKey(string $key): self
    {
        $key = array_key_exists($key, self::OPTIONS) ? $key : '24h';
        $option = self::OPTIONS[$key];

        return new self($key, CarbonImmutable::now()->subMinutes($option['minutes']), $option['bucket']);
    }

    /** Bucket keys (wall-clock epochs, see Stats) from $since to now, used to fill gaps in charts. */
    public function buckets(): array
    {
        $start = intdiv(self::wallClock($this->since), $this->bucketSeconds) * $this->bucketSeconds;

        return range($start, self::wallClock(CarbonImmutable::now()), $this->bucketSeconds);
    }

    public static function wallClock(CarbonImmutable $time): int
    {
        return $time->getTimestamp() + $time->getOffset();
    }
}

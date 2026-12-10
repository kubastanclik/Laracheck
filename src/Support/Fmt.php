<?php

namespace Phpguard\Laracheck\Support;

use Carbon\Carbon;

/** Number, duration and date formatting for the dashboard views. */
class Fmt
{
    public static function ms(float|int|string|null $ms): string
    {
        if ($ms === null || $ms === '') {
            return '–';
        }
        $ms = (float) $ms;

        return match (true) {
            $ms >= 60_000 => number_format($ms / 60_000, 1, ',', ' ').' min',
            $ms >= 1000 => number_format($ms / 1000, 2, ',', ' ').' s',
            $ms >= 10 => number_format($ms, 0, ',', ' ').' ms',
            default => number_format($ms, 1, ',', ' ').' ms',
        };
    }

    public static function num(float|int|string|null $n): string
    {
        $n = (float) $n;

        return match (true) {
            $n >= 1_000_000 => number_format($n / 1_000_000, 1, ',', ' ').'M',
            $n >= 10_000 => number_format($n / 1000, 1, ',', ' ').'K',
            default => number_format($n, 0, ',', ' '),
        };
    }

    public static function bytes(int|string|null $bytes): string
    {
        if (! $bytes) {
            return '–';
        }

        return number_format(((int) $bytes) / 1048576, 1, ',', ' ').' MB';
    }

    public static function ago(mixed $time): string
    {
        return $time ? Carbon::parse($time)->locale('pl')->diffForHumans() : '–';
    }

    public static function time(mixed $time): string
    {
        return $time ? Carbon::parse($time)->format('Y-m-d H:i:s') : '–';
    }

    /** Chart bucket key (wall-clock epoch) or microtime → label. */
    public static function wallClock(int|float $timestamp, string $format): string
    {
        return Carbon::createFromTimestamp($timestamp, 'UTC')->format($format);
    }

    /** A real unix timestamp (e.g. breadcrumb time) shown in the app timezone. */
    public static function epoch(int|float $timestamp, string $format): string
    {
        return Carbon::createFromTimestamp($timestamp, date_default_timezone_get())->format($format);
    }

    /** Current URL with extra/overridden query parameters. */
    public static function url(array $params): string
    {
        return request()->fullUrlWithQuery($params);
    }
}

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
            $ms >= 60_000 => self::number($ms / 60_000, 1).' min',
            $ms >= 1000 => self::number($ms / 1000, 2).' s',
            $ms >= 10 => self::number($ms, 0).' ms',
            default => self::number($ms, 1).' ms',
        };
    }

    public static function num(float|int|string|null $n): string
    {
        $n = (float) $n;

        return match (true) {
            $n >= 1_000_000 => self::number($n / 1_000_000, 1).'M',
            $n >= 10_000 => self::number($n / 1000, 1).'K',
            default => self::number($n, 0),
        };
    }

    public static function bytes(int|string|null $bytes): string
    {
        if (! $bytes) {
            return '–';
        }

        return (int) $bytes >= 1048576
            ? self::number(((int) $bytes) / 1048576, 1).' MB'
            : self::number(max(1, ((int) $bytes) / 1024), 0).' KB';
    }

    public static function ago(mixed $time): string
    {
        return $time ? Carbon::parse($time)->locale(I18n::locale())->diffForHumans() : '–';
    }

    /** Decimal and thousands separators of the dashboard language (1,234.5 / 1 234,5). */
    public static function number(float|int $value, int $decimals): string
    {
        return I18n::locale() === 'pl'
            ? number_format($value, $decimals, ',', "\u{00A0}")
            : number_format($value, $decimals, '.', ',');
    }

    /** Milliseconds as m:ss (session and replay lengths). */
    public static function clock(float|int|null $ms): string
    {
        $seconds = (int) round(((float) $ms) / 1000);

        return $seconds >= 3600
            ? sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60)
            : sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    /** "Chrome 131 · macOS" from a User-Agent header (good enough for a list; not a full parser). */
    public static function browser(?string $ua): string
    {
        if (! $ua) {
            return '–';
        }

        $browser = match (true) {
            (bool) preg_match('#Edg(?:e|A|iOS)?/(\d+)#', $ua, $m) => 'Edge '.$m[1],
            (bool) preg_match('#(?:OPR|Opera)/(\d+)#', $ua, $m) => 'Opera '.$m[1],
            (bool) preg_match('#Firefox/(\d+)#', $ua, $m) => 'Firefox '.$m[1],
            (bool) preg_match('#(?:Chrome|CriOS)/(\d+)#', $ua, $m) => 'Chrome '.$m[1],
            (bool) preg_match('#Version/(\d+)[\d.]* (?:Mobile/\S+ )?Safari#', $ua, $m) => 'Safari '.$m[1],
            default => null,
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        return implode(' · ', array_filter([$browser, $os])) ?: mb_substr($ua, 0, 40);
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

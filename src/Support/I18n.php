<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Translation\MessageSelector;

/**
 * The dashboard's own translations: English source strings, lang/{locale}.json for the rest.
 *
 * Kept apart from the app's translator on purpose: the package must never change how the host
 * application translates its own strings, and the app's lang files must not change the dashboard.
 */
class I18n
{
    public const LOCALES = ['en' => 'English', 'pl' => 'Polski'];

    private static ?string $locale = null;

    /** @var array<string, array<string, string>> */
    private static array $lines = [];

    public static function setLocale(?string $locale): void
    {
        self::$locale = isset(self::LOCALES[$locale]) ? $locale : 'en';
    }

    public static function locale(): string
    {
        return self::$locale ??= self::fallback();
    }

    /** Back to the configured default (e.g. between requests on Octane, or for alerts). */
    public static function reset(): void
    {
        self::$locale = null;
    }

    public static function t(string $text, array $replace = []): string
    {
        return self::replace(self::line($text), $replace);
    }

    /** Pluralised: "one|other" in English; Polish lines carry "one|few|many". :count is replaced. */
    public static function choice(string $text, int|float $count, array $replace = []): string
    {
        $locale = self::locale();
        $line = (new MessageSelector)->choose(self::line($text), $count, $locale);

        return self::replace($line, ['count' => $count] + $replace);
    }

    private static function line(string $text): string
    {
        $locale = self::locale();
        if ($locale === 'en') {
            return $text;
        }

        if (! isset(self::$lines[$locale])) {
            $file = dirname(__DIR__, 2)."/lang/{$locale}.json";
            self::$lines[$locale] = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: []) : [];
        }

        return self::$lines[$locale][$text] ?? $text;
    }

    private static function replace(string $line, array $replace): string
    {
        // longest keys first, so :count never eats the start of :countries
        uksort($replace, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($replace as $key => $value) {
            $line = str_replace(':'.$key, (string) $value, $line);
        }

        return $line;
    }

    private static function fallback(): string
    {
        $locale = function_exists('config') ? (string) config('laracheck.locale', 'en') : 'en';

        return isset(self::LOCALES[$locale]) ? $locale : 'en';
    }
}

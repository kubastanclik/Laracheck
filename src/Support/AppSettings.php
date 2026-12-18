<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Settings changed in the dashboard for the whole app (unlike Preferences, which are per browser).
 * Stored in laracheck_settings, read through the cache: they are needed on every page of the app.
 */
class AppSettings
{
    private const CACHE_KEY = 'laracheck:app-settings';

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(array $values): void
    {
        foreach ($values as $key => $value) {
            Db::table('settings')->updateOrInsert(['key' => $key], [
                'value' => json_encode($value),
                'updated_at' => now(),
                'created_at' => now(),
            ]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Db::table('settings')->pluck('value', 'key')
                ->map(fn ($value) => json_decode((string) $value, true))->all());
        } catch (Throwable) {
            return []; // not migrated yet
        }
    }
}

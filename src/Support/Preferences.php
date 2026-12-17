<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Dashboard look and language, chosen in Settings and kept per browser in a cookie
 * (several people sharing one dashboard can each pick their own).
 */
class Preferences
{
    public const COOKIE = 'laracheck_preferences';

    public const THEMES = ['system', 'light', 'dark'];

    public function __construct(public string $theme = 'system', public string $locale = 'en') {}

    public static function fromRequest(Request $request): self
    {
        $saved = json_decode((string) $request->cookie(self::COOKIE), true);
        $saved = is_array($saved) ? $saved : [];

        $theme = $saved['theme'] ?? config('laracheck.theme', 'system');
        $locale = $saved['locale'] ?? config('laracheck.locale', 'en');

        return new self(
            in_array($theme, self::THEMES, true) ? $theme : 'system',
            isset(I18n::LOCALES[$locale]) ? $locale : 'en',
        );
    }

    public static function current(): self
    {
        return app()->bound(self::class) ? app(self::class) : new self('system', I18n::locale());
    }

    public function cookie(): Cookie
    {
        return cookie(self::COOKIE, json_encode(['theme' => $this->theme, 'locale' => $this->locale]), 60 * 24 * 365);
    }
}

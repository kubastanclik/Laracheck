<?php

namespace Phpguard\Laracheck\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Dashboard look, language and editor, chosen in Settings and kept per browser in a cookie
 * (several people sharing one dashboard can each pick their own).
 */
class Preferences
{
    public const COOKIE = 'laracheck_preferences';

    public const THEMES = ['system', 'light', 'dark'];

    public function __construct(
        public string $theme = 'system',
        public string $locale = 'en',
        public ?string $editor = null,
        public ?string $projectPath = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $saved = json_decode((string) $request->cookie(self::COOKIE), true);
        $saved = is_array($saved) ? $saved : [];

        $theme = $saved['theme'] ?? config('laracheck.theme', 'system');
        $locale = $saved['locale'] ?? config('laracheck.locale', 'en');
        $editor = array_key_exists('editor', $saved) ? $saved['editor'] : (config('laracheck.editor') ?: config('app.editor'));
        $path = array_key_exists('project_path', $saved) ? $saved['project_path'] : config('laracheck.editor_path');

        return new self(
            in_array($theme, self::THEMES, true) ? $theme : 'system',
            isset(I18n::LOCALES[$locale]) ? $locale : 'en',
            is_string($editor) && isset(Editor::EDITORS[$editor]) ? $editor : null,
            is_string($path) && $path !== '' ? mb_substr($path, 0, 500) : null,
        );
    }

    public static function current(): self
    {
        if (app()->bound(self::class)) {
            return app(self::class);
        }

        $editor = config('laracheck.editor') ?: config('app.editor');

        return new self('system', I18n::locale(), is_string($editor) && isset(Editor::EDITORS[$editor]) ? $editor : null, config('laracheck.editor_path') ?: null);
    }

    public function cookie(): Cookie
    {
        return cookie(self::COOKIE, json_encode([
            'theme' => $this->theme, 'locale' => $this->locale, 'editor' => $this->editor, 'project_path' => $this->projectPath,
        ]), 60 * 24 * 365);
    }
}

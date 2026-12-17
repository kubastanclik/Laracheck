<?php

namespace Phpguard\Laracheck\Tests;

use Phpguard\Laracheck\Support\I18n;

class SettingsTest extends TestCase
{
    public function test_the_dashboard_speaks_english_by_default(): void
    {
        $this->actingAs($this->admin())->get('/laracheck')
            ->assertOk()->assertSee('Overview')->assertSee('lang="en"', false)->assertDontSee('Przegląd');
    }

    public function test_language_and_theme_are_saved_per_browser(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post('/laracheck/settings', ['locale' => 'pl', 'theme' => 'dark'])
            ->assertRedirect('/laracheck/settings')
            ->assertCookie('laracheck_preferences');

        $cookie = $response->getCookie('laracheck_preferences');

        $this->actingAs($admin)->withCookie('laracheck_preferences', $cookie->getValue())->get('/laracheck')
            ->assertOk()
            ->assertSee('Przegląd')
            ->assertSee('lang="pl"', false)
            ->assertSee('data-theme="dark"', false);
    }

    public function test_the_settings_page_shows_the_current_choice(): void
    {
        $this->actingAs($this->admin())->get('/laracheck/settings')
            ->assertOk()->assertSee('Theme')->assertSee('Language')->assertSee('Polski');
    }

    public function test_unknown_values_are_rejected(): void
    {
        $this->actingAs($this->admin())->post('/laracheck/settings', ['locale' => 'xx', 'theme' => 'neon'])
            ->assertSessionHasErrors(['locale', 'theme']);
    }

    public function test_the_default_language_comes_from_config(): void
    {
        config(['laracheck.locale' => 'pl']);

        $this->actingAs($this->admin())->get('/laracheck')->assertOk()->assertSee('Przegląd');
    }

    public function test_polish_plurals(): void
    {
        I18n::setLocale('pl');

        $this->assertSame('1 zapytanie', I18n::choice(':count query|:count queries', 1));
        $this->assertSame('3 zapytania', I18n::choice(':count query|:count queries', 3));
        $this->assertSame('5 zapytań', I18n::choice(':count query|:count queries', 5));

        I18n::setLocale('en');
        $this->assertSame('5 queries', I18n::choice(':count query|:count queries', 5));
    }

    public function test_every_dashboard_string_has_a_polish_translation(): void
    {
        $polish = json_decode(file_get_contents(dirname(__DIR__).'/lang/pl.json'), true, flags: JSON_THROW_ON_ERROR);

        $missing = array_values(array_diff(self::translatableStrings(), array_keys($polish)));

        $this->assertSame([], $missing, 'Missing in lang/pl.json');
    }

    /** Literal strings passed to I18n::t() / I18n::choice() anywhere in views and src. */
    private static function translatableStrings(): array
    {
        $root = dirname(__DIR__);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views'));
        $paths = [];
        foreach ($files as $file) {
            if ($file->isFile()) {
                $paths[] = $file->getPathname();
            }
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/src')) as $file) {
            if ($file->isFile()) {
                $paths[] = $file->getPathname();
            }
        }

        $strings = [];
        foreach ($paths as $path) {
            preg_match_all("/I18n::(?:t|choice)\(\s*'((?:[^'\\\\]|\\\\.)*)'/", file_get_contents($path), $m);
            foreach ($m[1] as $s) {
                $strings[] = stripslashes($s);
            }
        }

        return array_values(array_unique($strings));
    }
}

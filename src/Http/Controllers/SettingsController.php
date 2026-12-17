<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Preferences;

class SettingsController extends Controller
{
    public function edit(): View
    {
        return view('laracheck::settings', [
            'preferences' => Preferences::current(),
            'connection' => Db::connectionName() ?: config('database.default'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(Preferences::THEMES)],
            'locale' => ['required', Rule::in(array_keys(I18n::LOCALES))],
        ]);

        $preferences = new Preferences($data['theme'], $data['locale']);
        I18n::setLocale($preferences->locale);

        return redirect()->route('laracheck.settings')
            ->with('status', I18n::t('Settings saved.'))
            ->withCookie($preferences->cookie());
    }
}

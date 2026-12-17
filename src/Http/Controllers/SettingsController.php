<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Phpguard\Laracheck\Digest\Digest;
use Phpguard\Laracheck\Mail\DigestMail;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Editor;
use Phpguard\Laracheck\Support\I18n;
use Phpguard\Laracheck\Support\Preferences;
use Phpguard\Laracheck\Updates\UpdateChecker;

class SettingsController extends Controller
{
    public function edit(UpdateChecker $updates): View
    {
        return view('laracheck::settings', [
            'preferences' => Preferences::current(),
            'connection' => Db::connectionName() ?: config('database.default'),
            'updates' => $updates->cached(),
            'updatesEnabled' => $updates->enabled(),
            'installed' => $updates->current(),
        ]);
    }

    public function checkUpdates(UpdateChecker $updates): RedirectResponse
    {
        $updates->status(refresh: true);

        return redirect()->route('laracheck.settings')->withFragment('updates')->with('status', I18n::t('Checked for updates.'));
    }

    /** Called by the dashboard in the background when the cached status is missing or old. */
    public function updateStatus(UpdateChecker $updates): JsonResponse
    {
        $status = $updates->status();

        return response()->json(['outdated' => (bool) ($status['outdated'] ?? false), 'latest' => $status['latest'] ?? null]);
    }

    /** The weekly digest, now: to LARACHECK_DIGEST_EMAILS, or to you when none are set. */
    public function sendDigest(Request $request, Digest $digest): RedirectResponse
    {
        $to = (array) config('laracheck.digest.emails', []) ?: array_filter([$request->user()?->email]);
        if ($to === []) {
            return back()->with('status', I18n::t('No recipients: set LARACHECK_DIGEST_EMAILS.'));
        }

        Mail::to($to)->send(new DigestMail($digest->build()));

        return back()->with('status', I18n::t('Digest sent to :list.', ['list' => implode(', ', $to)]));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(Preferences::THEMES)],
            'locale' => ['required', Rule::in(array_keys(I18n::LOCALES))],
            'editor' => ['nullable', Rule::in(array_keys(Editor::EDITORS))],
            'project_path' => 'nullable|string|max:500',
        ]);

        $preferences = new Preferences($data['theme'], $data['locale'], $data['editor'] ?? null, $data['project_path'] ?? null);
        I18n::setLocale($preferences->locale);

        return redirect()->route('laracheck.settings')
            ->with('status', I18n::t('Settings saved.'))
            ->withCookie($preferences->cookie());
    }
}

<?php

namespace Phpguard\Laracheck\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Phpguard\Laracheck\Browser\ReplayPolicy;
use Phpguard\Laracheck\Browser\ReplayStore;
use Phpguard\Laracheck\Support\AppSettings;
use Phpguard\Laracheck\Digest\Digest;
use Phpguard\Laracheck\Mail\DigestMail;
use Illuminate\View\View;
use Phpguard\Laracheck\Support\Db;
use Phpguard\Laracheck\Support\Editor;
use Phpguard\Laracheck\Support\Fmt;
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
            'replayUsage' => ReplayStore::usage(),
            'replayDisk' => ReplayStore::disk(),
            'replayDiskConfigured' => ReplayStore::diskConfigured(),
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

    /** What is recorded, for the whole app (not just this browser): sampled, or only around errors. */
    public function updateReplay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'replay_mode' => ['required', Rule::in(ReplayPolicy::MODES)],
            'replay_before' => 'required_if:replay_mode,errors|nullable|integer|min:1|max:600',
            'replay_after' => 'required_if:replay_mode,errors|nullable|integer|min:0|max:600',
        ]);

        AppSettings::set(array_filter([
            'replay.mode' => $data['replay_mode'],
            'replay.before' => isset($data['replay_before']) ? (int) $data['replay_before'] : null,
            'replay.after' => isset($data['replay_after']) ? (int) $data['replay_after'] : null,
        ], fn ($v) => $v !== null));

        return redirect()->route('laracheck.settings')->withFragment('replay-mode')->with('status', I18n::t('Session replay settings saved.'));
    }

    /** Deletes session recordings older than the given number of days (0: all of them), files included. */
    public function pruneReplays(Request $request): RedirectResponse
    {
        $days = (int) $request->validate(['days' => 'required|integer|min:0|max:3650'])['days'];

        try {
            $deleted = ReplayStore::prune($days === 0 ? null : now()->subDays($days));
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('laracheck.settings')->withFragment('replays')
                ->with('status', I18n::t('Could not delete the recordings: :error', ['error' => $e->getMessage()]));
        }

        return redirect()->route('laracheck.settings')->withFragment('replays')->with('status',
            I18n::choice(':count recording chunk deleted (:size).|:count recording chunks deleted (:size).', $deleted['chunks'], ['size' => Fmt::bytes($deleted['bytes'])]));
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

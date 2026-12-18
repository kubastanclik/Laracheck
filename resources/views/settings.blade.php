@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Fmt')
@php
    $field = 'block text-[13px] font-medium mb-1.5';
    $themes = ['system' => I18n::t('System'), 'light' => I18n::t('Light'), 'dark' => I18n::t('Dark')];
    $browser = (array) config('laracheck.browser');
    $replay = (array) ($browser['replay'] ?? []);
    $pct = fn ($v) => rtrim(rtrim(number_format(((float) $v) * 100, 1, '.', ''), '0'), '.').'%';
@endphp
<x-laracheck::layouts.app :title="I18n::t('Settings')" :crumbs="config('app.name')">
    <form method="POST" action="{{ route('laracheck.settings.update') }}" class="max-w-3xl space-y-5">
        @csrf
        <x-laracheck::panel :title="I18n::t('Appearance')" :sub="I18n::t('saved in this browser')" body>
            <div class="space-y-5">
                <fieldset>
                    <legend class="{{ $field }}">{{ I18n::t('Theme') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-3">
                        @foreach ($themes as $key => $label)
                            <label class="theme-option" data-theme-preview="{{ $key }}">
                                <input type="radio" name="theme" value="{{ $key }}" class="sr-only" @checked(old('theme', $preferences->theme) === $key)>
                                <span class="theme-swatch" aria-hidden="true"><span></span><span></span><span></span></span>
                                <span class="text-[13px] font-medium">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('theme')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </fieldset>
                <div class="max-w-xs">
                    <label for="locale" class="{{ $field }}">{{ I18n::t('Language') }}</label>
                    <select id="locale" name="locale">
                        @foreach (I18n::LOCALES as $key => $label)<option value="{{ $key }}" @selected(old('locale', $preferences->locale) === $key)>{{ $label }}</option>@endforeach
                    </select>
                    @error('locale')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                    <p class="mt-1.5 text-xs text-faint">{{ I18n::t('Alert e-mails use LARACHECK_LOCALE (now: :locale).', ['locale' => config('laracheck.locale', 'en')]) }}</p>
                </div>
            </div>
        </x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('Editor')" :sub="I18n::t('file names in stack traces open in it')" body>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="editor" class="{{ $field }}">{{ I18n::t('Open files in') }}</label>
                    <select id="editor" name="editor">
                        <option value="">{{ I18n::t('No editor links') }}</option>
                        @foreach (\Phpguard\Laracheck\Support\Editor::EDITORS as $key => [$label])<option value="{{ $key }}" @selected(old('editor', $preferences->editor) === $key)>{{ $label }}</option>@endforeach
                    </select>
                    @error('editor')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="project_path" class="{{ $field }}">{{ I18n::t('Project folder on this computer') }}</label>
                    <input id="project_path" type="text" name="project_path" value="{{ old('project_path', $preferences->projectPath) }}" placeholder="{{ base_path() }}" class="font-mono">
                    <p class="mt-1 text-xs text-faint">{{ I18n::t('Needed when the app runs elsewhere (production, Docker). Empty: the same path as on the server.') }}</p>
                </div>
            </div>
        </x-laracheck::panel>
        <div class="flex justify-end"><button class="btn btn-primary" type="submit">{{ I18n::t('Save settings') }}</button></div>
    </form>

    <x-laracheck::panel :title="I18n::t('Updates')" class="max-w-3xl" body id="updates">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="text-[15px] font-medium">laracheck {{ $installed }}
                    @if ($updates && $updates['outdated'])<span class="chip chip-info ml-1">{{ I18n::t(':version available', ['version' => $updates['latest']]) }}</span>
                    @elseif ($updates && $updates['latest'] && ! $updates['development'])<span class="chip chip-good ml-1">{{ I18n::t('Up to date') }}</span>@endif
                </div>
                <div class="mt-1 text-xs text-faint">
                    @if (! $updatesEnabled){{ I18n::t('Checking is off (LARACHECK_UPDATE_CHECK=false).') }}
                    @elseif ($updates && $updates['checked_at']){{ I18n::t('Last checked :ago.', ['ago' => \Phpguard\Laracheck\Support\Fmt::ago($updates['checked_at'])]) }}
                    @else{{ I18n::t('Not checked yet.') }}@endif
                    @if ($updates && $updates['development']) {{ I18n::t('This is a development version, so it is not compared with releases.') }}@endif
                </div>
            </div>
            @if ($updatesEnabled)
                <form method="POST" action="{{ route('laracheck.updates.check') }}">@csrf<button class="btn btn-sm" type="submit">{{ I18n::t('Check now') }}</button></form>
            @endif
        </div>

        @if ($updates && $updates['outdated'])
            <div class="mt-5">
                <div class="mb-1.5 text-[13px] font-medium">{{ I18n::t('Update with') }}</div>
                <div class="flex items-center gap-2"><pre class="block-code grow" id="settings-update-command">php artisan laracheck:update</pre>
                    <button type="button" class="btn btn-sm" data-copy="#settings-update-command" data-copied="{{ I18n::t('Copied') }}">{{ I18n::t('Copy') }}</button></div>
                <p class="mt-1.5 text-xs text-faint">{{ I18n::t('Runs composer update for the package, the new migrations and a test event. Deploying with composer install works too: run php artisan migrate afterwards.') }}</p>
            </div>
            <div class="mt-6 space-y-5">
                @foreach ($updates['newer'] as $release)
                    <article class="border-t border-line-soft pt-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="{{ $release['url'] }}" class="font-mono text-[14px] font-medium" rel="noopener" target="_blank">{{ $release['version'] }}</a>
                            @if ($release['security'])<span class="chip chip-critical">{{ I18n::t('Security fix') }}</span>@endif
                            @if ($release['date'])<span class="text-xs text-faint">{{ \Phpguard\Laracheck\Support\Fmt::ago($release['date']) }}</span>@endif
                        </div>
                        <div class="release-notes mt-2 text-[13px] text-muted">{!! Str::markdown($release['notes'] ?: '', ['html_input' => 'escape', 'allow_unsafe_links' => false]) !!}</div>
                    </article>
                @endforeach
            </div>
        @endif
    </x-laracheck::panel>

    <x-laracheck::panel :title="I18n::t('Weekly digest')" class="max-w-3xl" body>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <p class="max-w-prose text-[13px] text-muted">
                @if (config('laracheck.digest.emails'))
                    {{ I18n::t('Sent weekly to :list (LARACHECK_DIGEST_EMAILS): errors, new issues, regressions, slow endpoints, failed jobs and cron, compared with the week before.', ['list' => implode(', ', config('laracheck.digest.emails'))]) }}
                @else
                    {{ I18n::t('Off. Set LARACHECK_DIGEST_EMAILS to get a weekly summary: errors, new issues, regressions, slow endpoints, failed jobs and cron, compared with the week before.') }}
                @endif
            </p>
            <form method="POST" action="{{ route('laracheck.digest.send') }}">@csrf<button class="btn btn-sm" type="submit">{{ I18n::t('Send now') }}</button></form>
        </div>
    </x-laracheck::panel>

    <form method="POST" action="{{ route('laracheck.settings.replay') }}" class="max-w-3xl" id="replay-mode">
        @csrf
        @php
            $replayMode = old('replay_mode', \Phpguard\Laracheck\Browser\ReplayPolicy::mode());
            $replayModes = [
                'sampled' => [I18n::t('A sample of sessions'), I18n::t(':percent of sessions in full; the others keep the last minute before a JavaScript error (LARACHECK_REPLAY_SAMPLE_RATE).', ['percent' => $pct($replay['session_sample_rate'] ?? 0.1)])],
                'errors' => [I18n::t('Only around errors'), I18n::t('Every session is recorded. When it ends, the recording is deleted if no error happened; otherwise only the moments around each error are kept, JavaScript errors and PHP exceptions of its requests alike.')],
            ];
        @endphp
        <x-laracheck::panel :title="I18n::t('Session replays')" :sub="I18n::t('what is recorded, for the whole app')" body>
            <fieldset class="grid gap-3 sm:grid-cols-2">
                <legend class="sr-only">{{ I18n::t('Recording mode') }}</legend>
                @foreach ($replayModes as $key => [$label, $hint])
                    <label class="theme-option !gap-1.5 !p-3.5">
                        <span class="flex items-center gap-2"><input type="radio" name="replay_mode" value="{{ $key }}" @checked($replayMode === $key)> <span class="text-[13.5px] font-medium">{{ $label }}</span></span>
                        <span class="text-xs leading-relaxed text-faint">{{ $hint }}</span>
                    </label>
                @endforeach
            </fieldset>
            @error('replay_mode')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
            <div class="mt-4 grid gap-4 sm:grid-cols-2" data-replay-window>
                <div>
                    <label for="replay_before" class="{{ $field }}">{{ I18n::t('Keep before an error (seconds)') }}</label>
                    <input id="replay_before" type="number" name="replay_before" min="1" max="600" value="{{ old('replay_before', \Phpguard\Laracheck\Browser\ReplayPolicy::before()) }}">
                    @error('replay_before')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="replay_after" class="{{ $field }}">{{ I18n::t('Keep after an error (seconds)') }}</label>
                    <input id="replay_after" type="number" name="replay_after" min="0" max="600" value="{{ old('replay_after', \Phpguard\Laracheck\Browser\ReplayPolicy::after()) }}">
                    @error('replay_after')<p class="mt-1 text-xs text-critical">{{ $message }}</p>@enderror
                </div>
                <p class="text-xs text-faint sm:col-span-2">{{ I18n::t('A kept part starts at the full page snapshot just before it (taken every :seconds s in this mode), so it can be a few seconds longer. Recordings are trimmed a couple of minutes after the session ends, by laracheck:alerts.', ['seconds' => intdiv(\Phpguard\Laracheck\Browser\ReplayPolicy::checkoutMs(), 1000)]) }}</p>
            </div>
            <div class="mt-4 flex justify-end"><button class="btn btn-primary" type="submit">{{ I18n::t('Save') }}</button></div>
        </x-laracheck::panel>
    </form>
    <script>
        (() => {
            const form = document.getElementById('replay-mode');
            const window_ = form.querySelector('[data-replay-window]');
            const sync = () => { window_.hidden = form.querySelector('input[name=replay_mode]:checked')?.value !== 'errors'; };
            form.querySelectorAll('input[name=replay_mode]').forEach((r) => r.addEventListener('change', sync));
            sync();
        })();
    </script>

    <x-laracheck::panel :title="I18n::t('Session replays')" :sub="I18n::t('storage')" class="max-w-3xl" body id="replays">
        @php
            $replayTotal = array_sum(array_column($replayUsage, 'bytes'));
            $where = fn (?string $disk) => $disk === null ? I18n::t('Database (:connection)', ['connection' => $connection]) : I18n::t('Disk :disk', ['disk' => $disk]);
        @endphp
        <div class="kv">
            <div>{{ I18n::t('New recordings go to') }}</div>
            <div>{{ $where($replayDisk) }}@if ($replayDisk) <span class="mono text-faint">{{ \Phpguard\Laracheck\Browser\ReplayStore::folder() }}/</span>@endif <span class="mono text-faint">LARACHECK_REPLAY_STORAGE</span></div>
            @forelse ($replayUsage as $usage)
                <div>{{ $where($usage['disk']) }}</div>
                <div><span class="font-medium">{{ Fmt::bytes($usage['bytes']) }}</span> <span class="text-faint">· {{ I18n::choice(':count chunk|:count chunks', $usage['chunks']) }}</span></div>
            @empty
                <div>{{ I18n::t('Space used') }}</div><div class="text-faint">{{ I18n::t('No recordings yet.') }}</div>
            @endforelse
            @if (count($replayUsage) > 1)
                <div>{{ I18n::t('Total') }}</div><div class="font-medium">{{ Fmt::bytes($replayTotal) }}</div>
            @endif
        </div>
        @unless ($replayDiskConfigured)
            <p class="mt-3 text-xs text-critical">{{ I18n::t('The disk :disk is not in config/filesystems.php: new recordings are not saved.', ['disk' => $replayDisk]) }}</p>
        @endunless

        <form method="POST" action="{{ route('laracheck.replays.prune') }}" class="mt-5 flex flex-wrap items-end gap-3 border-t border-line-soft pt-4"
              onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ I18n::t('Delete these recordings? This cannot be undone.') }}">
            @csrf
            <div>
                <label for="prune-days" class="{{ $field }}">{{ I18n::t('Delete recordings older than (days)') }}</label>
                <input id="prune-days" type="number" name="days" min="0" max="3650" required class="w-32" value="{{ old('days', (int) config('laracheck.retention_days', 14)) }}">
            </div>
            <button class="btn btn-sm btn-danger" type="submit" @disabled($replayUsage === [])>{{ I18n::t('Prune recordings') }}</button>
            <p class="w-full text-xs text-faint">{{ I18n::t('0 deletes every recording. Sessions with their page views, requests and errors are kept. laracheck:prune does the same daily for recordings older than the retention period.') }}</p>
            @error('days')<p class="w-full text-xs text-critical">{{ $message }}</p>@enderror
        </form>
    </x-laracheck::panel>

    <div class="max-w-3xl"><x-laracheck::ingest-warning /></div>

    <x-laracheck::panel :title="I18n::t('Configuration')" :sub="I18n::t('from config/laracheck.php and .env, read only')" class="max-w-3xl" body>
        <div class="kv">
            <div>{{ I18n::t('Recording') }}</div><div>{{ config('laracheck.enabled') ? I18n::t('on') : I18n::t('off') }} <span class="mono text-faint">LARACHECK_ENABLED</span></div>
            <div>{{ I18n::t('Environment') }}</div><div>{{ config('laracheck.environment') }}</div>
            <div>{{ I18n::t('Database connection') }}</div><div class="mono">{{ $connection }}</div>
            <div>{{ I18n::t('Sample rate') }}</div><div>{{ $pct(config('laracheck.sample_rate', 1)) }} <span class="mono text-faint">LARACHECK_SAMPLE_RATE</span></div>
            <div>{{ I18n::t('Retention') }}</div><div>{{ I18n::choice(':count day|:count days', (int) config('laracheck.retention_days', 14)) }} <span class="mono text-faint">LARACHECK_RETENTION_DAYS</span></div>
            <div>{{ I18n::t('Slow query') }}</div><div>≥ {{ config('laracheck.slow_query_ms', 100) }} ms <span class="mono text-faint">LARACHECK_SLOW_QUERY_MS</span></div>
            <div>{{ I18n::t('Browser SDK') }}</div><div>{{ ($browser['enabled'] ?? true) ? (($browser['inject'] ?? true) ? I18n::t('on, added to every HTML page') : I18n::t('on, via the :directive Blade directive', ['directive' => '@'.'laracheckBrowser'])) : I18n::t('off') }} <span class="mono text-faint">LARACHECK_BROWSER</span></div>
            <div>{{ I18n::t('Browser limits') }}</div><div>{{ I18n::t(':session payloads per minute per session, :ip per IP', ['session' => Fmt::num($browser['rate_limit'] ?? 120), 'ip' => Fmt::num($browser['ip_rate_limit'] ?? 5000)]) }} <span class="mono text-faint">LARACHECK_BROWSER_RATE_LIMIT, LARACHECK_BROWSER_IP_RATE_LIMIT</span></div>
            <div>{{ I18n::t('Session replays') }}</div><div>{{ \Phpguard\Laracheck\Browser\ReplayPolicy::keepsOnlyErrors()
                ? I18n::t('only around errors: :before s before, :after s after', ['before' => \Phpguard\Laracheck\Browser\ReplayPolicy::before(), 'after' => \Phpguard\Laracheck\Browser\ReplayPolicy::after()])
                : I18n::t(':sessions of sessions, :errors of sessions with an error', ['sessions' => $pct($replay['session_sample_rate'] ?? 0.1), 'errors' => $pct($replay['error_sample_rate'] ?? 1)]) }}</div>
            <div>{{ I18n::t('Privacy') }}</div><div>{{ ($replay['mask_all_text'] ?? false) ? I18n::t('all text and inputs masked') : I18n::t('inputs masked; data-laracheck-mask hides text, data-laracheck-block hides elements') }}</div>
        </div>
    </x-laracheck::panel>
</x-laracheck::layouts.app>

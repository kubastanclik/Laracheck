@use('Phpguard\Laracheck\Support\I18n')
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
        <div class="flex justify-end"><button class="btn btn-primary" type="submit">{{ I18n::t('Save settings') }}</button></div>
    </form>

    <x-laracheck::panel :title="I18n::t('Configuration')" :sub="I18n::t('from config/laracheck.php and .env, read only')" class="max-w-3xl" body>
        <div class="kv">
            <div>{{ I18n::t('Recording') }}</div><div>{{ config('laracheck.enabled') ? I18n::t('on') : I18n::t('off') }} <span class="mono text-faint">LARACHECK_ENABLED</span></div>
            <div>{{ I18n::t('Environment') }}</div><div>{{ config('laracheck.environment') }}</div>
            <div>{{ I18n::t('Database connection') }}</div><div class="mono">{{ $connection }}</div>
            <div>{{ I18n::t('Sample rate') }}</div><div>{{ $pct(config('laracheck.sample_rate', 1)) }} <span class="mono text-faint">LARACHECK_SAMPLE_RATE</span></div>
            <div>{{ I18n::t('Retention') }}</div><div>{{ I18n::choice(':count day|:count days', (int) config('laracheck.retention_days', 14)) }} <span class="mono text-faint">LARACHECK_RETENTION_DAYS</span></div>
            <div>{{ I18n::t('Slow query') }}</div><div>≥ {{ config('laracheck.slow_query_ms', 100) }} ms <span class="mono text-faint">LARACHECK_SLOW_QUERY_MS</span></div>
            <div>{{ I18n::t('Browser SDK') }}</div><div>{{ ($browser['enabled'] ?? true) ? (($browser['inject'] ?? true) ? I18n::t('on, added to every HTML page') : I18n::t('on, via the :directive Blade directive', ['directive' => '@'.'laracheckBrowser'])) : I18n::t('off') }} <span class="mono text-faint">LARACHECK_BROWSER</span></div>
            <div>{{ I18n::t('Session replays') }}</div><div>{{ I18n::t(':sessions of sessions, :errors of sessions with an error', ['sessions' => $pct($replay['session_sample_rate'] ?? 0.1), 'errors' => $pct($replay['error_sample_rate'] ?? 1)]) }}</div>
            <div>{{ I18n::t('Privacy') }}</div><div>{{ ($replay['mask_all_text'] ?? false) ? I18n::t('all text and inputs masked') : I18n::t('inputs masked; data-laracheck-mask hides text, data-laracheck-block hides elements') }}</div>
        </div>
    </x-laracheck::panel>
</x-laracheck::layouts.app>

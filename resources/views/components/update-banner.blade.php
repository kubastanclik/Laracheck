@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Updates\UpdateChecker')
{{-- Reads the cached update status only; when there is none yet, laracheck.js asks for it in the background. --}}
@php $checker = app(UpdateChecker::class); $update = $checker->cached(); @endphp
@if ($update && $update['outdated'])
    <div data-update-banner data-version="{{ $update['latest'] }}"
         class="mb-5 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-lg border px-4 py-2.5 text-[13px] {{ $update['security'] ? 'border-critical/30 bg-critical/8' : 'border-accent/25 bg-accent/6' }}" role="status">
        <svg viewBox="0 0 24 24" class="size-4 shrink-0 {{ $update['security'] ? 'text-critical' : 'text-accent' }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
        <span class="grow">
            <span class="font-medium">{{ I18n::t('laracheck :version is available', ['version' => $update['latest']]) }}</span>
            <span class="text-muted">{{ I18n::t('(you have :current).', ['current' => $update['current']]) }}</span>
            @if ($update['security'])<span class="chip chip-critical ml-1">{{ I18n::t('Security fix') }}</span>@endif
            <a href="{{ route('laracheck.settings') }}#updates" class="link ml-1">{{ I18n::t('What\'s new') }}</a>
        </span>
        <code class="mono rounded-md bg-surface px-2 py-1 ring-1 ring-line" id="update-command">php artisan laracheck:update</code>
        <button type="button" class="btn btn-sm" data-copy="#update-command" data-copied="{{ I18n::t('Copied') }}">{{ I18n::t('Copy') }}</button>
        <button type="button" class="btn btn-sm" data-dismiss-update aria-label="{{ I18n::t('Hide until the next version') }}" title="{{ I18n::t('Hide until the next version') }}">✕</button>
    </div>
@elseif (! $update && $checker->enabled())
    <span hidden data-update-ping="{{ route('laracheck.updates.status') }}"></span>
@endif

@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@php
    // change against the window before the deploy: worse is red, better is green
    $delta = function ($after, $before, bool $higherIsWorse = true) {
        if ($after === null || $before === null || (float) $before == 0.0) {
            return null;
        }
        $change = ((float) $after - (float) $before) / (float) $before * 100;
        $worse = $higherIsWorse ? $change > 5 : $change < -5;
        $better = $higherIsWorse ? $change < -5 : $change > 5;

        return [($change > 0 ? '+' : '').round($change).'%', $worse ? 'text-critical' : ($better ? 'text-good' : 'text-faint')];
    };
    $rows = [
        [I18n::t('p95 response time'), Fmt::ms($after['p95']), Fmt::ms($before['p95']), $delta($after['p95'], $before['p95'])],
        [I18n::t('5xx responses'), $after['error_rate'] === null ? '–' : $after['error_rate'].'%', $before['error_rate'] === null ? '–' : $before['error_rate'].'%', $delta($after['error_rate'], $before['error_rate'])],
        [I18n::t('Exceptions'), Fmt::num($after['exceptions']), Fmt::num($before['exceptions']), $delta($after['exceptions'], $before['exceptions'])],
        [I18n::t('Failed jobs'), Fmt::num($after['failed_jobs']), Fmt::num($before['failed_jobs']), $delta($after['failed_jobs'], $before['failed_jobs'])],
        [I18n::t('Requests'), Fmt::num($after['requests']), Fmt::num($before['requests']), null],
    ];
@endphp
<x-laracheck::layouts.app :title="$deploy->release" :crumbs="I18n::t('Releases')">
    <x-slot:actions>
        @if ($deploy->url)<a href="{{ $deploy->url }}" class="btn" rel="noopener" target="_blank">{{ I18n::t('Release notes') }} ↗</a>@endif
    </x-slot:actions>

    <x-laracheck::panel body>
        <div class="kv">
            <div>{{ I18n::t('Deployed') }}</div><div class="tabular-nums">{{ Fmt::time($deploy->deployed_at) }} <span class="text-faint">({{ Fmt::ago($deploy->deployed_at) }})</span></div>
            <div>{{ I18n::t('Environment') }}</div><div>{{ $deploy->environment ?? '–' }}</div>
            <div>{{ I18n::t('Previous release') }}</div><div>@if ($previous)<a href="{{ route('laracheck.releases.show', $previous->id) }}" class="mono">{{ $previous->release }}</a>@else – @endif</div>
            <div>{{ I18n::t('Next release') }}</div><div>@if ($next)<a href="{{ route('laracheck.releases.show', $next->id) }}" class="mono">{{ $next->release }}</a>@else{{ I18n::t('current') }}@endif</div>
            @if ($deploy->notes)<div>{{ I18n::t('Notes') }}</div><div class="whitespace-pre-line">{{ $deploy->notes }}</div>@endif
        </div>
    </x-laracheck::panel>

    <x-laracheck::panel :title="I18n::t('Before and after the deploy')" :sub="I18n::t(':minutes min on each side', ['minutes' => Fmt::num($windowMinutes)])">
        <table class="data">
            <thead><tr><th></th><th class="num">{{ I18n::t('After') }}</th><th class="num">{{ I18n::t('Before') }}</th><th class="num">{{ I18n::t('Change') }}</th></tr></thead>
            <tbody>
            @foreach ($rows as [$label, $afterValue, $beforeValue, $change])
                <tr>
                    <td class="w-full">{{ $label }}</td>
                    <td class="num font-medium">{{ $afterValue }}</td>
                    <td class="num text-muted">{{ $beforeValue }}</td>
                    <td class="num {{ $change[1] ?? 'text-faint' }}">{{ $change[0] ?? '–' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </x-laracheck::panel>

    <div class="grid gap-5 lg:grid-cols-2">
        @foreach ([[I18n::t('New in this release'), $newIssues, I18n::t('No new issues: nice deploy.')], [I18n::t('Regressions'), $regressions, I18n::t('Nothing resolved came back.')]] as [$title, $list, $empty])
            <x-laracheck::panel :title="$title" :sub="Fmt::num($list->count())">
                @forelse ($list as $issue)
                    <a href="{{ route('laracheck.issues.show', $issue) }}" class="flex items-start justify-between gap-4 border-b border-line-soft px-5 py-3 no-underline last:border-0 hover:bg-sunken/50 hover:text-ink">
                        <div class="min-w-0"><div class="flex items-center gap-2"><x-laracheck::platform :platform="$issue->platform" /><span class="truncate font-medium">{{ class_basename($issue->exception_class) }}</span></div><div class="mt-0.5 truncate text-[13px] text-muted">{{ $issue->message }}</div></div>
                        <div class="shrink-0 font-medium tabular-nums">{{ Fmt::num($issue->events_count) }}×</div>
                    </a>
                @empty
                    <x-laracheck::empty :title="$empty" />
                @endforelse
            </x-laracheck::panel>
        @endforeach
    </div>
</x-laracheck::layouts.app>

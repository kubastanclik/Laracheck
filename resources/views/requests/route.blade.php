@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
<x-laracheck::layouts.app :period="$period" :title="$method.' '.($route ?? I18n::t('(no route)'))" :crumbs="I18n::t('Requests')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-1.5">
            @foreach ($statuses as $code => $count)<span class="inline-flex items-center gap-1"><x-laracheck::http-status :code="$code" /><span class="text-xs text-faint tabular-nums">{{ Fmt::num($count) }}×</span></span>@endforeach
        </div>
        <x-laracheck::search :value="$search" :placeholder="I18n::t('Filter by URL, user or IP…')" />
    </x-slot:actions>
    <div class="grid gap-5 lg:grid-cols-2">
        <x-laracheck::panel :title="I18n::t('Requests')" body><x-laracheck::chart :series="$series" :label="I18n::t('Number of requests')" /></x-laracheck::panel>
        <x-laracheck::panel :title="I18n::t('p95 response time')" body><x-laracheck::chart :series="$p95Series" unit="ms" :label="I18n::t('p95 response time')" /></x-laracheck::panel>
    </div>
    <x-laracheck::panel :title="I18n::t('Slowest requests')" :sub="I18n::t('click to see their SQL queries and HTTP calls')">
        @if ($slowest->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No requests in this period')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Time') }}</th><th>URL</th><th>{{ I18n::t('Status') }}</th><th class="num">{{ I18n::t('Duration') }}</th><th class="num">SQL</th><th class="num">{{ I18n::t('Memory') }}</th><th>{{ I18n::t('User') }}</th></tr></thead>
                    <tbody>
                    @foreach ($slowest as $r)
                        <tr>
                            <td class="whitespace-nowrap"><a href="{{ route('laracheck.requests.show', [$r->id]) }}" class="tabular-nums">{{ Fmt::time($r->occurred_at) }}</a></td>
                            <td class="mono max-w-0 w-full truncate text-muted">{{ $r->url }}</td>
                            <td><x-laracheck::http-status :code="$r->status_code" /></td>
                            <td class="num font-medium">{{ Fmt::ms($r->duration_ms) }}</td>
                            <td class="num">{{ $r->query_count }} <span class="text-faint">/ {{ Fmt::ms($r->query_ms) }}</span></td>
                            <td class="num text-faint">{{ Fmt::bytes($r->memory_peak) }}</td>
                            <td class="whitespace-nowrap text-faint">{{ $r->user_id ?? '–' }}@if ($r->session_id) <a href="{{ route('laracheck.sessions.show', $r->session_id) }}" class="ml-1 text-xs" title="{{ I18n::t('Browser session') }}">▶</a>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
</x-laracheck::layouts.app>

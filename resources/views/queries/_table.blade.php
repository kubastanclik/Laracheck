{{-- Rows of one query listing ($kind: n-plus-one | slow | all). $sortLink is optional (full listings only). --}}
@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Highlighter')
@php
    $sortable = fn ($key, $label) => isset($sortLink) ? $sortLink($key, $label) : e($label);
    $show = fn ($row) => route('laracheck.queries.show', [$row->sql_hash, 'period' => $period->key]);
@endphp
<div class="overflow-x-auto">
    <table class="data">
        @if ($kind === 'n-plus-one')
            <thead><tr><th>{{ I18n::t('Query') }}</th><th class="num">{!! $sortable('traces', I18n::t('Requests / jobs')) !!}</th><th class="num">{!! $sortable('max_repeats', I18n::t('Max repeats')) !!}</th><th></th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr data-section="n-plus-one">
                    <td class="w-full min-w-80">
                        <a href="{{ $show($row) }}" class="sql block no-underline hover:opacity-80">{!! Highlighter::sql(Str::limit($row->statement, 300)) !!}</a>
                        <div class="mt-0.5 flex items-center gap-2 text-xs text-faint"><span class="chip chip-warning">N+1</span><x-laracheck::location :value="$row->location" /></div>
                    </td>
                    <td class="num">{{ Fmt::num($row->traces) }}</td>
                    <td class="num font-medium text-warning">{{ Fmt::num($row->max_repeats) }}×</td>
                    <td class="whitespace-nowrap"><a href="{{ route('laracheck.traces.show', [$row->example_trace]) }}" class="text-xs text-faint no-underline hover:text-ink">{{ I18n::t('Example') }} →</a></td>
                </tr>
            @endforeach
            </tbody>
        @elseif ($kind === 'slow')
            <thead><tr><th>{{ I18n::t('Query') }}</th><th class="num">{!! $sortable('slow_count', I18n::t('Slow runs')) !!}</th><th class="num">{!! $sortable('avg_ms', I18n::t('Average')) !!}</th><th class="num">{!! $sortable('max_ms', I18n::t('Slowest')) !!}</th></tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr data-section="slow">
                    <td class="w-full min-w-80">
                        <a href="{{ $show($row) }}" class="sql block no-underline hover:opacity-80">{!! Highlighter::sql(Str::limit($row->statement, 300)) !!}</a>
                        <div class="mt-0.5 text-xs text-faint"><x-laracheck::location :value="$row->location" /></div>
                    </td>
                    <td class="num">{{ Fmt::num($row->slow_count) }}</td>
                    <td class="num">{{ Fmt::ms($row->avg_ms) }}</td>
                    <td class="num font-medium text-critical">{{ Fmt::ms($row->max_ms) }}</td>
                </tr>
            @endforeach
            </tbody>
        @else
            <thead><tr>
                <th>{{ I18n::t('Query') }}</th>
                <th class="num">{!! $sortable('total', I18n::t('Count')) !!}</th>
                <th class="num">{!! $sortable('total_ms', I18n::t('Total time')) !!}</th>
                <th class="num">{!! $sortable('avg_ms', I18n::t('Average')) !!}</th>
                <th class="num">{!! $sortable('p95', 'p95') !!}</th>
                <th class="num">{!! $sortable('max_ms', I18n::t('Max')) !!}</th>
            </tr></thead>
            <tbody>
            @foreach ($rows as $row)
                <tr data-section="all">
                    <td class="w-full min-w-80"><a href="{{ $show($row) }}" class="sql block no-underline hover:opacity-80">{!! Highlighter::sql(Str::limit($row->statement, 300)) !!}</a><div class="mt-0.5 text-xs text-faint">{{ $row->connection_name }}@if ($row->location) · <x-laracheck::location :value="$row->location" />@endif</div></td>
                    <td class="num">{{ Fmt::num($row->total) }}</td>
                    <td class="num font-medium">{{ Fmt::ms($row->total_ms) }}</td>
                    <td class="num">{{ Fmt::ms($row->avg_ms) }}</td>
                    <td class="num">{{ Fmt::ms($row->p95) }}</td>
                    <td class="num text-faint">{{ Fmt::ms($row->max_ms) }}</td>
                </tr>
            @endforeach
            </tbody>
        @endif
    </table>
</div>

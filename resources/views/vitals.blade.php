@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Http\Controllers\WebVitalsController')
@php
    $names = ['lcp' => 'LCP', 'inp' => 'INP', 'cls' => 'CLS', 'fcp' => 'FCP', 'ttfb' => 'TTFB'];
    $hints = ['lcp' => I18n::t('Largest Contentful Paint'), 'inp' => I18n::t('Interaction to Next Paint'), 'cls' => I18n::t('Cumulative Layout Shift'),
        'fcp' => I18n::t('First Contentful Paint'), 'ttfb' => I18n::t('Time to First Byte')];
    $labels = ['good' => I18n::t('Good'), 'warning' => I18n::t('Needs improvement'), 'critical' => I18n::t('Poor')];
    $format = fn ($metric, $value) => $value === null ? '–' : ($metric === 'cls' ? Fmt::number((float) $value, 2) : Fmt::ms($value));
@endphp
<x-laracheck::layouts.app :period="$period" title="Web Vitals" :crumbs="config('app.name')">
    <x-slot:actions><x-laracheck::search :value="$search" :placeholder="I18n::t('Filter pages…')" :keep="['period', 'device']" /></x-slot:actions>

    <nav class="segmented" aria-label="{{ I18n::t('Device') }}">
        @foreach ([null => I18n::t('All devices'), 'desktop' => I18n::t('Desktop'), 'mobile' => I18n::t('Mobile')] as $key => $label)
            <a href="{{ Fmt::url(['device' => $key ?: null]) }}" class="{{ $device === ($key ?: null) ? 'on' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>

    <x-laracheck::tiles>
        @foreach ($names as $metric => $name)
            @php $rating = WebVitalsController::rating($metric, $overall->{$metric} ?? null); @endphp
            <div class="card px-4 py-3.5" title="{{ $hints[$metric] }}">
                <div class="flex items-center justify-between gap-2 text-xs text-faint"><span>{{ $name }} <span class="opacity-70">p75</span></span>@if ($rating)<span class="chip chip-dot chip-{{ $rating }}">{{ $labels[$rating] }}</span>@endif</div>
                <div class="mt-1.5 text-[22px] leading-tight font-semibold tracking-[-0.02em] tabular-nums">{{ $format($metric, $overall->{$metric} ?? null) }}</div>
                <div class="mt-0.5 truncate text-xs text-faint">{{ $hints[$metric] }}</div>
            </div>
        @endforeach
    </x-laracheck::tiles>

    <x-laracheck::panel :title="I18n::t('LCP over time')" sub="p75" body><x-laracheck::chart :series="$series" unit="ms" :label="I18n::t('Largest Contentful Paint, 75th percentile')" /></x-laracheck::panel>

    <x-laracheck::panel :title="I18n::t('Pages')" :sub="I18n::t(':count page views', ['count' => Fmt::num($overall->views ?? 0)])">
        @if ($pages->isEmpty())
            <x-laracheck::empty :title="$search ? I18n::t('Nothing matches “:term”.', ['term' => $search]) : I18n::t('No measurements in this period')"
                :hint="$search ? null : I18n::t('The browser SDK measures every page view and sends the results when the visitor leaves the page.')" />
        @else
            <div class="overflow-x-auto">
                <table class="data">
                    <thead><tr><th>{{ I18n::t('Page') }}</th><th class="num">{{ I18n::t('Views') }}</th>@foreach ($names as $name)<th class="num">{{ $name }}</th>@endforeach</tr></thead>
                    <tbody>
                    @foreach ($pages as $page)
                        <tr>
                            <td class="mono w-full">{{ $page->path }}</td>
                            <td class="num">{{ Fmt::num($page->views) }}</td>
                            @foreach ($names as $metric => $name)
                                @php $rating = WebVitalsController::rating($metric, $page->{$metric}); @endphp
                                <td class="num {{ $rating === 'critical' ? 'font-medium text-critical' : ($rating === 'warning' ? 'text-warning' : '') }}" @if ($rating) title="{{ $labels[$rating] }}" @endif>
                                    @if ($rating && $rating !== 'good')<span class="mr-1 inline-block size-1.5 rounded-full bg-current align-middle" aria-hidden="true"></span>@endif{{ $format($metric, $page->{$metric}) }}@if ($rating)<span class="sr-only"> ({{ $labels[$rating] }})</span>@endif
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-laracheck::panel>
    <p class="text-xs text-faint">{{ I18n::t('75th percentile of real visits, as in Google Search Console. Good: LCP ≤ 2.5 s, INP ≤ 200 ms, CLS ≤ 0.1.') }}</p>
</x-laracheck::layouts.app>

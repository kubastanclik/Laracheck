@props(['series' => [], 'unit' => 'count', 'tone' => null, 'label' => ''])
@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@php
    $values = array_map(fn ($p) => (float) $p[1], $series);
    $max = $values ? max($values) : 0;
    // round the axis top up to a clean 1/2/5 x 10^n step
    $nice = 1;
    if ($max > 0) {
        $exp = 10 ** floor(log10($max));
        foreach ([1, 2, 5, 10] as $m) {
            if ($m * $exp >= $max) { $nice = $m * $exp; break; }
        }
    }
    $format = fn ($v) => $unit === 'ms' ? Fmt::ms($v) : ($v < 10 && floor($v) != $v ? Fmt::number($v, 1) : Fmt::num($v));
    $span = count($series) > 1 ? $series[1][0] - $series[0][0] : 3600;
    $timeFormat = $span >= 86400 ? 'd.m' : ($span >= 3600 ? 'd.m H:i' : 'H:i');
@endphp
<div class="chart {{ $tone }}" role="img" aria-label="{{ $label }}">
    <div class="chart-plot">
        @foreach ([1, 0.5, 0] as $f)
            <div class="chart-grid" style="top: {{ (1 - $f) * 100 }}%"><span>{{ $format($nice * $f) }}</span></div>
        @endforeach
        <div class="chart-bars">
            @foreach ($series as [$ts, $value])
                <div class="chart-col" data-tip="{{ e(Fmt::wallClock($ts, $timeFormat)) }} · <b>{{ e($format($value)) }}</b>">
                    <div class="chart-bar {{ $value <= 0 ? 'zero' : '' }}" style="height: {{ $nice > 0 ? round($value / $nice * 100, 2) : 0 }}%"></div>
                </div>
            @endforeach
        </div>
    </div>
    @if ($series)
        <div class="chart-x">
            <span>{{ Fmt::wallClock($series[0][0], $timeFormat) }}</span>
            <span>{{ Fmt::wallClock($series[intdiv(count($series), 2)][0], $timeFormat) }}</span>
            <span>{{ I18n::t('now') }}</span>
        </div>
    @endif
    <div class="chart-tip"></div>
</div>

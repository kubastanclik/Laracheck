@use('Phpguard\Laracheck\Support\Highlighter')
@php
    $inApp = $frame['in_app'] ?? false;
    $context = $frame['context'] ?? [];
    $code = $context ? Highlighter::php($context) : [];
@endphp
<details class="frame {{ $inApp ? 'app' : 'vendor' }}" @if ($open && $code) open @endif>
    <summary>
        @if ($inApp)<span class="chip chip-info">app</span>@endif
        <span class="loc">{{ $frame['file'] ?? '[internal]' }}@isset($frame['line']):{{ $frame['line'] }}@endisset<span class="text-faint">{{ isset($frame['column']) ? ':'.$frame['column'] : '' }}</span></span>
        <span class="fn">{{ isset($frame['class']) ? $frame['class'].'::' : '' }}{{ $frame['function'] ?? '' }}{{ isset($frame['function']) ? '()' : '' }}</span>
    </summary>
    @if ($code)
        <div class="code">
            @foreach ($code as $lineNo => $html)
                <div class="{{ (int) $lineNo === (int) ($frame['line'] ?? 0) ? 'hl' : '' }}"><span>{{ $lineNo }}</span><span>{!! $html !!}</span></div>
            @endforeach
        </div>
    @endif
</details>

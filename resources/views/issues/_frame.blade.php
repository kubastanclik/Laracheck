@php $inApp = $frame['in_app'] ?? false; $context = $frame['context'] ?? []; @endphp
<details class="frame {{ $inApp ? 'app' : 'vendor' }}" @if ($open) open @endif>
    <summary>
        @if ($inApp)<span class="chip chip-info">app</span>@endif
        <span class="loc">{{ $frame['file'] ?? '[internal]' }}@isset($frame['line']):{{ $frame['line'] }}@endisset</span>
        <span class="fn">{{ isset($frame['class']) ? $frame['class'].'::' : '' }}{{ $frame['function'] ?? '' }}()</span>
    </summary>
    @if ($context)
        <div class="code">
            @foreach ($context as $lineNo => $code)
                <div class="{{ (int) $lineNo === (int) ($frame['line'] ?? 0) ? 'hl' : '' }}"><span>{{ $lineNo }}</span><span>{{ $code }}</span></div>
            @endforeach
        </div>
    @endif
</details>

@use('Phpguard\Laracheck\Support\Highlighter')
@use('Phpguard\Laracheck\Support\Editor')
@use('Phpguard\Laracheck\Support\I18n')
@php
    $inApp = $frame['in_app'] ?? false;
    $context = $frame['context'] ?? [];
    $code = $context ? (($frame['lang'] ?? 'php') === 'js' ? Highlighter::js($context) : Highlighter::php($context)) : [];
    // browser frames point at URLs; source-mapped ones carry the original file instead
    $editor = ! preg_match('#^https?://#', $frame['file'] ?? '') ? Editor::url($frame['file'] ?? null, $frame['line'] ?? null) : null;
@endphp
<details class="frame {{ $inApp ? 'app' : 'vendor' }}" @if ($open && $code) open @endif>
    <summary>
        @if ($inApp)<span class="chip chip-info">app</span>@endif
        <span class="loc">{{ $frame['file'] ?? '[internal]' }}@isset($frame['line']):{{ $frame['line'] }}@endisset<span class="text-faint">{{ isset($frame['column']) ? ':'.$frame['column'] : '' }}</span></span>
        <span class="fn">{{ isset($frame['class']) ? $frame['class'].'::' : '' }}{{ $frame['function'] ?? '' }}{{ isset($frame['function']) ? '()' : '' }}</span>
        @if ($editor)<a href="{{ $editor }}" class="editor-open" title="{{ I18n::t('Open in editor') }}" aria-label="{{ I18n::t('Open in editor') }}"><svg viewBox="0 0 24 24" class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 01-1 1H5a1 1 0 01-1-1V7a1 1 0 011-1h5"/></svg></a>@endif
    </summary>
    @if ($code || isset($frame['minified']))
        @isset($frame['minified'])<div class="border-t border-line-soft px-3.5 py-1.5 font-mono text-[11.5px] text-faint">{{ I18n::t('minified: :location', ['location' => $frame['minified']]) }}</div>@endisset
    @endif
    @if ($code)
        <div class="code">
            @foreach ($code as $lineNo => $html)
                <div class="{{ (int) $lineNo === (int) ($frame['line'] ?? 0) ? 'hl' : '' }}"><span>{{ $lineNo }}</span><span>{!! $html !!}</span></div>
            @endforeach
        </div>
    @endif
</details>

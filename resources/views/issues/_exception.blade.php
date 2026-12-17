@use('Phpguard\Laracheck\Support\I18n')
{{-- One exception (class, message, frames). Used for the main exception and each "previous". --}}
@php
    $frames = $exception['frames'] ?? [];
    $firstApp = collect($frames)->search(fn ($f) => $f['in_app'] ?? false);
    // consecutive framework/vendor frames are collapsed into one expandable group
    $groups = [];
    foreach ($frames as $i => $frame) {
        $inApp = $frame['in_app'] ?? false;
        $last = array_key_last($groups);
        if (! $inApp && $last !== null && ! $groups[$last]['app']) {
            $groups[$last]['frames'][$i] = $frame;
        } else {
            $groups[] = ['app' => $inApp, 'frames' => [$i => $frame]];
        }
    }
@endphp
<div class="frames">
    @forelse ($groups as $group)
        @if (! $group['app'] && count($group['frames']) > 1)
            <details class="frame vendor-group">
                <summary><span>{{ I18n::choice(':count framework or vendor frame|:count framework or vendor frames', count($group['frames'])) }}</span></summary>
                <div class="frames nested">
                    @foreach ($group['frames'] as $i => $frame)
                        @include('laracheck::issues._frame', ['frame' => $frame, 'open' => false])
                    @endforeach
                </div>
            </details>
        @else
            @foreach ($group['frames'] as $i => $frame)
                @include('laracheck::issues._frame', ['frame' => $frame, 'open' => $i === $firstApp])
            @endforeach
        @endif
    @empty
        <div class="empty">{{ I18n::t('No stack trace.') }}</div>
    @endforelse
</div>

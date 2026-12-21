@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Http\Controllers\AssetController')
@php
    $started = \Carbon\Carbon::parse($session->started_at);
    $duration = $started->diffInMilliseconds(\Carbon\Carbon::parse($session->last_seen_at));
    $kinds = ['page' => I18n::t('Page view'), 'request' => I18n::t('Request'), 'error' => I18n::t('Error'), 'socket' => 'WebSocket'];
@endphp
<x-laracheck::layouts.app :title="I18n::t('Session')" :heading="Str::limit($session->entry_url, 90)" :crumbs="I18n::t('Sessions').' · '.$session->id">
    @if ($session->has_replay)
        <x-slot:head><script src="{{ AssetController::url('replay.js') }}" defer></script></x-slot:head>
    @endif

    @php [$browserName, $os] = array_pad(explode(' · ', Fmt::browser($session->user_agent), 2), 2, null); @endphp
    <x-laracheck::tiles>
        <x-laracheck::tile :label="I18n::t('Duration')" :value="Fmt::clock($duration)" />
        <x-laracheck::tile :label="I18n::t('Pages')" :value="Fmt::num($session->page_views)" />
        <x-laracheck::tile :label="I18n::t('Errors')" :value="Fmt::num(collect($timeline)->where('kind', 'error')->count())" :bad="collect($timeline)->contains('kind', 'error')" />
        <x-laracheck::tile :label="I18n::t('User')" :value="$session->user_id ?? '–'" />
        <x-laracheck::tile :label="I18n::t('Browser')" :value="$browserName" :hint="implode(' · ', array_filter([$os, $session->screen]))" />
    </x-laracheck::tiles>

    <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_380px]">
        <x-laracheck::panel :title="I18n::t('Replay')" body>
            @if (($session->replay_policy ?? null) === 'errors' && ! $session->replay_finalized_at && $session->has_replay)
                <p class="mb-3 text-xs text-faint">{{ I18n::t('Recorded in full for now. Once the session ends, only the moments around its errors are kept, or the recording is deleted if there were none.') }}</p>
            @endif
            @if ($session->has_replay)
                <div class="replay" id="replay" data-src="{{ route('laracheck.sessions.replay', $session->id) }}" data-start="{{ request('t') }}"
                     data-label-play="{{ I18n::t('Play') }}" data-label-pause="{{ I18n::t('Pause') }}" data-label-error="{{ I18n::t('Could not load the recording.') }}">
                    <div class="replay-stage" data-stage><div class="replay-message" data-message>{{ I18n::t('Loading the recording…') }}</div></div>
                    <div class="replay-controls">
                        <button type="button" class="btn btn-sm w-20 justify-center" data-toggle disabled>{{ I18n::t('Play') }}</button>
                        <span class="w-24 shrink-0 text-xs text-muted tabular-nums" data-clock>0:00 / 0:00</span>
                        <div class="replay-track" data-track role="slider" tabindex="0" aria-label="{{ I18n::t('Position in the recording') }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                            <div class="replay-progress" data-progress></div>
                        </div>
                        <select class="!h-7 !w-auto !px-2 !text-xs" data-speed aria-label="{{ I18n::t('Speed') }}">
                            @foreach ([1, 2, 4, 8] as $speed)<option value="{{ $speed }}">{{ $speed }}×</option>@endforeach
                        </select>
                        <label class="hidden items-center gap-1.5 text-xs whitespace-nowrap text-muted sm:inline-flex"><input type="checkbox" data-skip checked> {{ I18n::t('Skip idle') }}</label>
                    </div>
                </div>
            @elseif (($session->replay_policy ?? null) === 'errors' && $session->replay_finalized_at)
                <x-laracheck::empty :title="I18n::t('No error in this session')" :hint="I18n::t('Only recordings around errors are kept (Settings), so this one was deleted when the session ended.')" />
            @else
                <x-laracheck::empty :title="I18n::t('No recording for this session')"
                    :hint="I18n::t('Sessions are recorded at LARACHECK_REPLAY_SAMPLE_RATE; the others keep their last minute only when a JavaScript error happens.')" />
            @endif
        </x-laracheck::panel>

        <x-laracheck::panel :title="I18n::t('Timeline')" :sub="I18n::choice(':count event|:count events', count($timeline))">
            @if ($timeline === [])
                <x-laracheck::empty :title="I18n::t('Nothing recorded yet')" />
            @else
                <ol class="timeline" data-timeline>
                    @foreach ($timeline as $item)
                        <li class="tl-item tl-{{ $item['kind'] }} {{ ! empty($item['bad']) ? 'tl-bad' : '' }}" data-at="{{ $item['at'] }}" data-kind="{{ $item['kind'] }}">
                            <button type="button" class="tl-time" data-seek="{{ $item['at'] }}" title="{{ I18n::t('Jump to this moment') }}" @disabled(! $session->has_replay)>{{ Fmt::clock(max(0, $item['at'] - $origin)) }}</button>
                            <div class="min-w-0 grow">
                                <div class="flex items-center gap-1.5">
                                    <span class="tl-kind">{{ $kinds[$item['kind']] }}</span>
                                    @if (! empty($item['status']))<x-laracheck::http-status :code="(int) $item['status']" />@endif
                                    @if (($item['platform'] ?? null))<x-laracheck::platform :platform="$item['platform']" />@endif
                                    @if (! empty($item['duration']))<span class="text-xs text-faint tabular-nums">{{ Fmt::ms($item['duration']) }}</span>@endif
                                </div>
                                <div class="truncate text-[13px] {{ $item['kind'] === 'error' ? 'font-medium text-critical' : '' }}" title="{{ $item['title'] }}">
                                    @if ($item['url'])<a href="{{ $item['url'] }}" class="no-underline hover:underline {{ $item['kind'] === 'error' ? '!text-critical' : '' }}">{{ $item['title'] }}</a>@else{{ $item['title'] }}@endif
                                </div>
                                @if ($item['detail'] && $item['detail'] !== $item['title'])<div class="truncate text-xs text-faint" title="{{ $item['detail'] }}">{{ $item['detail'] }}</div>@endif
                            </div>
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-laracheck::panel>
    </div>

    <x-laracheck::panel :title="I18n::t('Details')" body>
        <div class="kv">
            <div>ID</div><div class="mono">{{ $session->id }}</div>
            <div>{{ I18n::t('Entry page') }}</div><div class="mono">{{ $session->entry_url }}</div>
            <div>{{ I18n::t('Started') }}</div><div class="tabular-nums">{{ Fmt::time($session->started_at) }}</div>
            <div>{{ I18n::t('Last activity') }}</div><div class="tabular-nums">{{ Fmt::time($session->last_seen_at) }}</div>
            <div>IP</div><div class="mono">{{ $session->ip ?? '–' }}</div>
            <div>User-Agent</div><div class="text-muted">{{ $session->user_agent ?? '–' }}</div>
            <div>{{ I18n::t('Environment') }}</div><div>{{ $session->environment ?? '–' }}</div>
            @if ($session->has_replay)<div>{{ I18n::t('Recording size') }}</div><div>{{ Fmt::bytes($session->replay_bytes) }}</div>@endif
        </div>
    </x-laracheck::panel>
</x-laracheck::layouts.app>

@use('Phpguard\Laracheck\Browser\IngestStats')
@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Support\I18n')
{{-- Browser payloads turned away in the last hour: sessions, errors or replays are missing because of it. --}}
@php
    $rejected = IngestStats::rejectedLastHour();
    $reasons = [
        'rate_limit' => [I18n::t('rate limit'), I18n::t('raise LARACHECK_BROWSER_RATE_LIMIT (per session) or LARACHECK_BROWSER_IP_RATE_LIMIT (per IP), or let Laravel see real visitor IPs behind your proxy (trustProxies)')],
        'too_large' => [I18n::t('too large'), I18n::t('raise LARACHECK_BROWSER_MAX_PAYLOAD_KB')],
        'bad_request' => [I18n::t('malformed'), I18n::t('usually a proxy or extension changing the request')],
        'invalid' => [I18n::t('not from the SDK'), I18n::t('requests without a valid session')],
        'error' => [I18n::t('storage error'), I18n::t('check the laravel log and that all laracheck migrations ran')],
    ];
@endphp
@if ($rejected)
    <div data-ingest-rejected class="rounded-lg border border-warning/30 bg-warning/8 px-4 py-3 text-[13px]" role="status">
        <div class="font-medium text-warning">{{ I18n::choice(':count browser payload was rejected in the last hour, so some sessions, errors or replays are missing.|:count browser payloads were rejected in the last hour, so some sessions, errors or replays are missing.', array_sum($rejected), ['count' => Fmt::num(array_sum($rejected))]) }}</div>
        <ul class="mt-1.5 space-y-0.5 text-muted">
            @foreach ($rejected as $reason => $count)
                <li><span class="font-medium text-ink tabular-nums">{{ Fmt::num($count) }}</span> × {{ $reasons[$reason][0] }}: {{ $reasons[$reason][1] }}</li>
            @endforeach
        </ul>
    </div>
@endif

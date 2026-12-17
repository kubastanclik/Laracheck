@use('Phpguard\Laracheck\Support\I18n')
@use('Phpguard\Laracheck\Support\Fmt')
@use('Phpguard\Laracheck\Digest\Digest')
@php
    $now = $d['now']; $prev = $d['previous'];
    // [label, value now, change, higher is worse]
    $metrics = [
        [I18n::t('Errors'), Fmt::num($now['errors']), Digest::change($now['errors'], $prev['errors']), true],
        [I18n::t('New issues'), Fmt::num($d['new_issues_count']), null, true],
        [I18n::t('p95 response time'), Fmt::ms($now['p95']), Digest::change($now['p95'], $prev['p95']), true],
        [I18n::t('5xx responses'), $now['error_rate'] === null ? '–' : $now['error_rate'].'%', Digest::change($now['error_rate'], $prev['error_rate']), true],
        [I18n::t('Failed jobs'), Fmt::num($now['failed_jobs']), Digest::change($now['failed_jobs'], $prev['failed_jobs']), true],
        [I18n::t('Failed or missed cron runs'), Fmt::num($now['failed_tasks']), Digest::change($now['failed_tasks'], $prev['failed_tasks']), true],
        [I18n::t('Requests'), Fmt::num($now['requests']), Digest::change($now['requests'], $prev['requests']), false],
        [I18n::t('Browser sessions'), Fmt::num($now['sessions']), Digest::change($now['sessions'], $prev['sessions']), false],
    ];
    if ($now['lcp'] !== null) {
        $metrics[] = ['LCP p75', Fmt::ms($now['lcp']), Digest::change($now['lcp'], $prev['lcp']), true];
    }
    $color = fn (?string $change, bool $higherIsWorse) => $change === null ? '#74747f'
        : ((str_starts_with($change, '+') xor ! $higherIsWorse) ? '#c62f22' : '#1d8a4e');
    $cell = 'padding:14px 16px;border:1px solid #ececef;vertical-align:top;width:33%';
    $h2 = 'font-size:15px;margin:28px 0 10px;color:#17171c';
    $row = 'padding:8px 0;border-bottom:1px solid #f0f0f2;font-size:13px';
@endphp
<div style="font-family:-apple-system,'Segoe UI',Helvetica,Arial,sans-serif;color:#17171c;max-width:640px;margin:0 auto;padding:8px">
    <div style="font-size:13px;color:#74747f">laracheck · {{ config('app.name') }} · {{ config('laracheck.environment') }}</div>
    <h1 style="font-size:22px;margin:6px 0 4px;letter-spacing:-0.02em">{{ I18n::t('The last :days days', ['days' => $d['days']]) }}</h1>
    <div style="font-size:13px;color:#74747f">{{ $d['from']->format('Y-m-d') }} – {{ $d['to']->format('Y-m-d') }}, {{ I18n::t('compared with the :days days before', ['days' => $d['days']]) }}</div>

    <table role="presentation" cellspacing="0" cellpadding="0" style="width:100%;border-collapse:collapse;margin-top:18px">
        @foreach (array_chunk($metrics, 3) as $chunk)
            <tr>
                @foreach ($chunk as [$label, $value, $change, $higherIsWorse])
                    <td style="{{ $cell }}">
                        <div style="font-size:12px;color:#74747f">{{ $label }}</div>
                        <div style="font-size:20px;font-weight:600;margin-top:4px">{{ $value }}</div>
                        <div style="font-size:12px;margin-top:2px;color:{{ $color($change, $higherIsWorse) }}">{{ $change ?? I18n::t('no data to compare') }}</div>
                    </td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <p style="font-size:13px;color:#55555f;margin-top:14px">
        {{ I18n::t(':unresolved unresolved issues in total, :regressions regressions this period.', ['unresolved' => Fmt::num($d['unresolved']), 'regressions' => Fmt::num($d['regressions'])]) }}
    </p>

    @if ($d['new_issues']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ I18n::t('New issues') }}</h2>
        @foreach ($d['new_issues'] as $issue)
            <div style="{{ $row }}"><a href="{{ route('laracheck.issues.show', $issue) }}" style="color:#1f6fd1;text-decoration:none;font-weight:600">{{ $issue->exception_class }}</a>
                <span style="color:#74747f">· {{ Fmt::num($issue->events_count) }}×</span><div style="color:#55555f">{{ Str::limit($issue->message, 140) }}</div></div>
        @endforeach
    @endif

    @if ($d['top_issues']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ I18n::t('Most frequent errors') }}</h2>
        @foreach ($d['top_issues'] as $issue)
            <div style="{{ $row }}"><a href="{{ route('laracheck.issues.show', $issue) }}" style="color:#1f6fd1;text-decoration:none">{{ class_basename($issue->exception_class) }}</a>
                <span style="color:#74747f">· {{ I18n::choice(':count event|:count events', (int) $issue->week_events) }}</span></div>
        @endforeach
    @endif

    @if ($d['slow_routes']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ I18n::t('Slowest endpoints') }} <span style="font-weight:400;color:#74747f">p95</span></h2>
        @foreach ($d['slow_routes'] as $route)
            <div style="{{ $row }}"><span style="font-family:Menlo,monospace;font-size:12px;color:#74747f">{{ $route->method }}</span> {{ $route->route ?? I18n::t('(no route)') }}
                <span style="float:right;font-weight:600">{{ Fmt::ms($route->p95) }}</span></div>
        @endforeach
    @endif

    @if ($d['deploys']->isNotEmpty())
        <h2 style="{{ $h2 }}">{{ I18n::t('Deploys') }}</h2>
        <div style="font-size:13px;color:#55555f">@foreach ($d['deploys'] as $deploy){{ $deploy->release }} ({{ Fmt::time($deploy->deployed_at) }})@if (! $loop->last), @endif @endforeach</div>
    @endif

    <p style="margin-top:28px"><a href="{{ route('laracheck.overview') }}" style="display:inline-block;background:#17171c;color:#ffffff;text-decoration:none;padding:10px 16px;border-radius:8px;font-size:14px;font-weight:600">{{ I18n::t('Open laracheck') }}</a></p>
    <p style="font-size:12px;color:#8a8a96;margin-top:20px">{{ I18n::t('Sent weekly to the addresses in LARACHECK_DIGEST_EMAILS.') }}</p>
</div>

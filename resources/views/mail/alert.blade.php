@use('Phpguard\Laracheck\Support\I18n')
<div style="font-family: -apple-system, Segoe UI, sans-serif; color: #111; max-width: 600px">
    <h2 style="margin: 0 0 12px">{{ $subjectLine }}</h2>
    <pre style="white-space: pre-wrap; background: #f5f5f4; padding: 12px; border-radius: 6px; font-size: 13px">{{ $body }}</pre>
    @if ($link)
        <p><a href="{{ $link }}">{{ I18n::t('Open in laracheck') }}</a></p>
    @endif
</div>

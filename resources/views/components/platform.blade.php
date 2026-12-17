@props(['platform'])
@use('Phpguard\Laracheck\Support\I18n')
@if ($platform === 'javascript')<span class="chip chip-js" title="{{ I18n::t('Frontend (JavaScript)') }}">JS</span>@else<span class="chip" title="{{ I18n::t('Backend (PHP)') }}">PHP</span>@endif

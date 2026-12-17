@props(['value' => null, 'file' => null, 'line' => null])
@use('Phpguard\Laracheck\Support\Editor')
@use('Phpguard\Laracheck\Support\I18n')
{{-- "path/File.php:21", linked to the developer's editor when one is set in Settings. --}}
@php
    $text = $value ?? ($file !== null ? $file.($line ? ':'.$line : '') : null);
    $url = $value !== null ? Editor::location($value) : Editor::url($file, $line);
@endphp
@if ($text !== null && $text !== '')
    @if ($url)<a href="{{ $url }}" {{ $attributes->merge(['class' => 'editor-link']) }} title="{{ I18n::t('Open in editor') }}">{{ $text }}</a>@else<span {{ $attributes }}>{{ $text }}</span>@endif
@endif

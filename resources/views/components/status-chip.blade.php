@props(['status'])
@use('Phpguard\Laracheck\Support\I18n')
@php
    $map = [
        'unresolved' => ['critical', I18n::t('Unresolved')], 'resolved' => ['good', I18n::t('Resolved')], 'ignored' => ['', I18n::t('Ignored')],
        'processed' => ['good', I18n::t('OK')], 'failed' => ['critical', I18n::t('Failed')], 'released' => ['warning', I18n::t('Retried')],
        'finished' => ['good', I18n::t('OK')], 'skipped' => ['warning', I18n::t('Skipped')], 'missed' => ['critical', I18n::t('Missed')],
    ];
    [$tone, $label] = $map[$status] ?? ['', $status];
@endphp
<span class="chip chip-dot {{ $tone ? 'chip-'.$tone : '' }}">{{ $label }}</span>

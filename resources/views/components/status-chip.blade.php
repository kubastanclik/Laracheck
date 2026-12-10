@props(['status'])
@php
    $map = [
        'unresolved' => ['critical', 'Nierozwiązany'], 'resolved' => ['good', 'Rozwiązany'], 'ignored' => ['', 'Ignorowany'],
        'processed' => ['good', 'OK'], 'failed' => ['critical', 'Błąd'], 'released' => ['warning', 'Ponowiony'],
        'finished' => ['good', 'OK'], 'skipped' => ['warning', 'Pominięty'],
    ];
    [$tone, $label] = $map[$status] ?? ['', $status];
@endphp
<span class="chip {{ $tone }}">{{ $label }}</span>

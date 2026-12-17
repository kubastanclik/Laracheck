@props(['level'])
@php $tone = match ($level) { 'emergency', 'alert', 'critical', 'error' => 'critical', 'warning' => 'warning', 'notice', 'info' => 'info', default => '' }; @endphp
<span class="chip {{ $tone ? 'chip-'.$tone : '' }} font-mono uppercase">{{ $level }}</span>

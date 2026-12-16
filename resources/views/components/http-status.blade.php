@props(['code'])
@php $tone = $code >= 500 ? 'critical' : ($code >= 400 ? 'warning' : 'good'); @endphp
<span class="chip chip-{{ $tone }} font-mono tabular-nums">{{ $code }}</span>

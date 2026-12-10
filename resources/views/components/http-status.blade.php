@props(['code'])
@php $tone = $code >= 500 ? 'critical' : ($code >= 400 ? 'warning' : 'good'); @endphp
<span class="chip {{ $tone }}">{{ $code }}</span>

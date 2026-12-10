@props(['label', 'value', 'bad' => false])
<div class="tile">
    <div class="label">{{ $label }}</div>
    <div class="value {{ $bad ? 'bad' : '' }}">{{ $value }}</div>
</div>

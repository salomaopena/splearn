@props(['type' => 'info', 'icon' => null])
@php($icon ??= ['success' => 'bi-check-circle', 'warning' => 'bi-exclamation-triangle', 'danger' => 'bi-x-octagon'][$type] ?? 'bi-info-circle')
<div {{ $attributes->class(['flash', "flash--$type"]) }} role="{{ $type === 'danger' ? 'alert' : 'status' }}">
  <i class="bi {{ $icon }}" aria-hidden="true"></i>
  <span>{{ $slot }}</span>
</div>

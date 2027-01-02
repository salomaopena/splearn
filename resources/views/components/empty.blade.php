{{-- A page or section with nothing to show yet. --}}
@props(['icon', 'title', 'text'])
<div {{ $attributes->class(['panel', 'empty']) }}>
  <span class="empty__icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span>
  <h2>{{ $title }}</h2>
  <p>{{ $text }}</p>
  {{ $slot }}
</div>

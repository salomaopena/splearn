{{-- Side menu of a section. Phones: a button with the current page and the list under it. --}}
@php($open = collect($side['items'])->firstWhere('active', true))
<div class="dropdown d-md-none mb-2">
  <button class="btn btn-ghost side-select w-100 d-flex justify-content-between align-items-center" type="button" data-bs-toggle="dropdown" aria-expanded="false"><span>{{ $open['label'] }}</span><i class="bi bi-chevron-down" aria-hidden="true"></i></button>
  <ul class="dropdown-menu w-100">
    @foreach ($side['items'] as $item)
    <li><a @class(['dropdown-item', 'active' => $item['active']]) href="{{ $item['href'] }}" @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a></li>
    @endforeach
  </ul>
</div>
<nav class="side-nav d-none d-md-block" aria-label="{{ $side['label'] }}">
  <ul>
    @foreach ($side['items'] as $item)
    <li><a href="{{ $item['href'] }}" @if ($item['active']) class="is-active" aria-current="page" @endif>{{ $item['label'] }}</a></li>
    @endforeach
  </ul>
</nav>

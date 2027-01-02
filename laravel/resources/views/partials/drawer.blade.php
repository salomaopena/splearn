{{-- Every page of the platform is here; the bar at the top does not grow. --}}
@php($groups = array_filter([
    $current?->title() => $tabs,
    __('drawer.general') => array_filter($drawer, fn ($i) => ! $i['staff']),
    __('drawer.manage') => array_filter($drawer, fn ($i) => $i['staff']),
]))
<div class="offcanvas offcanvas-start app-drawer" tabindex="-1" id="appDrawer" aria-labelledby="appDrawerLabel">
  <div class="offcanvas-header">
    <span class="brand" id="appDrawerLabel">@include('partials.brand')<span class="visually-hidden">{{ __('app.menu_title') }}</span></span>
    <button type="button" class="icon-btn ms-auto" data-bs-dismiss="offcanvas" aria-label="{{ __('app.menu_close') }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
  </div>
  <div class="offcanvas-body">
    <nav aria-label="{{ __('app.menu_title') }}">
      @foreach ($groups as $heading => $items)
      <h2 class="drawer-heading">{{ $heading }}</h2>
      <ul class="drawer-list">
        @foreach ($items as $item)
        <li><a href="{{ $item['href'] }}" @if ($item['active']) class="is-active" aria-current="page" @endif><i class="bi {{ $item['icon'] }}" aria-hidden="true"></i> <span class="flex-grow-1">{{ $item['label'] }}</span>@if ($item['count'])<span class="counter">{{ fmt_number($item['count']) }}</span>@endif</a></li>
        @endforeach
      </ul>
      @if ($loop->first && $mine)
      <h2 class="drawer-heading">{{ __('drawer.recent') }}</h2>
      <ul class="drawer-list drawer-list--courses">
        @foreach ($mine as $c)
        <li><a href="{{ route('courses.show', $c->slug) }}"><span class="course-dot" aria-hidden="true"><i class="bi bi-mortarboard"></i></span><span class="flex-grow-1">{{ $c->title() }}</span>
          @if ($c === $current)<i class="bi bi-check2" role="img" aria-label="{{ __('catalog.current') }}"></i>@endif</a></li>
        @endforeach
      </ul>
      @endif
      @endforeach
    </nav>

    <div class="drawer-prefs d-sm-none">
      <hr>
      <div class="d-flex gap-2">
        <a class="btn btn-ghost flex-fill" href="{{ here_with(['lang' => $nextLang]) }}" hreflang="{{ $nextLang }}"><i class="bi bi-translate me-1" aria-hidden="true"></i>{{ __('app.language') }}: {{ config('splearn.languages')[$nextLang] }}</a>
        <button class="btn btn-ghost flex-fill" type="button" data-theme-toggle><i class="bi bi-sun i-sun me-1" aria-hidden="true"></i><i class="bi bi-moon-stars i-moon me-1" aria-hidden="true"></i>{{ __('app.theme') }}</button>
      </div>
    </div>
  </div>
</div>

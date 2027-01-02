<header class="app-header">
  <div class="topbar">
    <button class="icon-btn" type="button" data-bs-toggle="offcanvas" data-bs-target="#appDrawer" aria-controls="appDrawer" aria-label="{{ __('app.menu_open') }}">
      <i class="bi bi-list" aria-hidden="true"></i>
    </button>
    <a class="brand" href="{{ url('/') }}" aria-label="{{ config('splearn.name') }}">@include('partials.brand')</a>

    <nav class="crumbs" aria-label="{{ __('app.breadcrumb') }}">
      <a href="{{ config('splearn.institution_url') }}" class="crumbs__org">{{ config('splearn.institution') }}</a>
      <span class="crumbs__sep" aria-hidden="true">/</span>
      @if ($current)
      <a href="{{ route('courses.show', $current->slug) }}" class="crumbs__course">{{ $current->slug }}</a>
      @else
      <a href="{{ route('courses.index') }}" class="crumbs__course">{{ __('catalog.title') }}</a>
      @endif
    </nav>

    <div class="topbar__actions">
      <form class="search search--inline" role="search" action="{{ route('search') }}" method="get">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input type="search" id="appSearch" name="q" value="{{ is_string($q = request()->query('q')) ? $q : '' }}" maxlength="100" placeholder="{{ __('app.search_hint') }}" aria-label="{{ __('app.search') }}">
        <kbd>/</kbd>
      </form>
      <button class="icon-btn d-md-none" type="button" data-bs-toggle="collapse" data-bs-target="#searchRow" aria-expanded="false" aria-controls="searchRow" aria-label="{{ __('app.search_open') }}">
        <i class="bi bi-search" aria-hidden="true"></i>
      </button>

      <a class="icon-btn bell-btn" href="{{ route('notifications.index') }}" title="{{ __('notif.title') }}" aria-label="{{ __('notif.title') }}{{ $unread ? ' ('.__('notif.unread_n', ['n' => $unread]).')' : '' }}">
        <i class="bi {{ $unread ? 'bi-bell-fill' : 'bi-bell' }}" aria-hidden="true"></i>
        @if ($unread)<span class="bell-btn__count" aria-hidden="true">{{ $unread > 9 ? '9+' : $unread }}</span>@endif
      </a>

      {{-- Language and theme: here from tablets up, in the drawer on phones --}}
      <a class="icon-btn lang-btn d-none d-sm-inline-grid" href="{{ here_with(['lang' => $nextLang]) }}" hreflang="{{ $nextLang }}" aria-label="{{ __('app.lang_switch') }}" title="{{ __('app.lang_switch') }}">{{ config('splearn.languages')[$nextLang] }}</a>
      <button class="icon-btn d-none d-sm-inline-grid" type="button" data-theme-toggle aria-label="{{ __('app.theme_toggle') }}" title="{{ __('app.theme_toggle') }}">
        <i class="bi bi-sun i-sun" aria-hidden="true"></i><i class="bi bi-moon-stars i-moon" aria-hidden="true"></i>
      </button>

      <div class="dropdown">
        <button class="avatar-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('user.menu') }}"><x-avatar :user="$user" /></button>
        <ul class="dropdown-menu dropdown-menu-end">
          <li class="px-3 py-2 small text-body-secondary">
            {{ __('user.signed_as') }}<br>
            <strong class="text-body">{{ $user->name }}</strong>
            <span class="role-badge role-badge--{{ $user->role }}">{{ __('role.'.$user->role) }}</span>
          </li>
          <li><hr class="dropdown-divider"></li>
          <li><a class="dropdown-item" href="{{ route('profile.show') }}"><i class="bi bi-person me-2" aria-hidden="true"></i>{{ __('user.profile') }}</a></li>
          <li><a class="dropdown-item" href="{{ route('certificates.index') }}"><i class="bi bi-award me-2" aria-hidden="true"></i>{{ __('drawer.certificates') }}</a></li>
          <li><a class="dropdown-item" href="{{ route('notifications.index') }}"><i class="bi bi-bell me-2" aria-hidden="true"></i>{{ __('notif.title') }}</a></li>
          <li><hr class="dropdown-divider"></li>
          <li>
            <form method="post" action="{{ route('logout') }}">
              @csrf
              <button class="dropdown-item" type="submit"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>{{ __('user.signout') }}</button>
            </form>
          </li>
        </ul>
      </div>
    </div>
  </div>

  <div class="collapse d-md-none" id="searchRow">
    <form class="search search--row" role="search" action="{{ route('search') }}" method="get">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input type="search" name="q" maxlength="100" placeholder="{{ __('app.search_hint') }}" aria-label="{{ __('app.search') }}">
    </form>
  </div>

  <nav class="tabs" aria-label="{{ __('app.tabs') }}">
    {{-- Phones: the list scrolls sideways. Tablets and up: tabs that do not fit go to "…" (assets/js/app.js). --}}
    <ul class="tabs__list" id="tabsList">
      @foreach ($bar as $tab)
      <li class="tabs__item" data-tab="{{ $tab['id'] }}">
        <a href="{{ $tab['href'] }}" @class(['tabs__link', 'is-active' => $tab['active']]) @if ($tab['active']) aria-current="page" @endif>
          <i class="bi {{ $tab['icon'] }}" aria-hidden="true"></i> <span>{{ $tab['label'] }}</span>
        </a>
      </li>
      @endforeach
    </ul>
    <div class="dropdown tabs__more" id="tabsMore" hidden>
      <button class="icon-btn icon-btn--sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('app.more') }}"><i class="bi bi-three-dots" aria-hidden="true"></i></button>
      <ul class="dropdown-menu dropdown-menu-end">
        @foreach ($bar as $tab)
        <li data-tab="{{ $tab['id'] }}" hidden><a @class(['dropdown-item', 'active' => $tab['active']]) href="{{ $tab['href'] }}"><i class="bi {{ $tab['icon'] }} me-2" aria-hidden="true"></i>{{ $tab['label'] }}</a></li>
        @endforeach
      </ul>
    </div>
  </nav>
</header>

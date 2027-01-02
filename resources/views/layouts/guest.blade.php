{{-- Pages for who is not signed in: a card in the middle, no menus. --}}
@php($languages = array_keys(config('splearn.languages')))
@php($nextLang = $languages[(array_search(app()->getLocale(), $languages, true) + 1) % count($languages)])
@include('partials.head', ['title' => $title])
<body>
<a class="skip-link" href="#main">{{ __('app.skip') }}</a>
<main id="main" class="auth">
  <div class="auth__tools">
    <a class="icon-btn lang-btn" href="{{ here_with(['lang' => $nextLang]) }}" hreflang="{{ $nextLang }}" aria-label="{{ __('app.lang_switch') }}">{{ config('splearn.languages')[$nextLang] }}</a>
    <button class="icon-btn" type="button" data-theme-toggle aria-label="{{ __('app.theme_toggle') }}">
      <i class="bi bi-sun i-sun" aria-hidden="true"></i><i class="bi bi-moon-stars i-moon" aria-hidden="true"></i>
    </button>
  </div>
  <div class="auth__card panel">
    <a class="brand auth__brand" href="{{ url('/') }}" aria-label="{{ config('splearn.name') }}">@include('partials.brand')</a>
    <h1 class="auth__title">{{ $title }}</h1>
    @yield('before')
    @include('partials.flash')
    @yield('content')
  </div>
  <p class="auth__foot">{{ config('splearn.name') }} · © {{ date('Y') }} {{ __('footer.rights') }}
    @if ($source = config('splearn.source_url')) · <a href="{{ $source }}" rel="noopener">{{ __('footer.source') }}</a>@endif</p>
</main>
@include('partials.scripts')
</body>
</html>

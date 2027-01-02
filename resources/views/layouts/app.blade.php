{{-- Every page of who is signed in. The menus come from App\View\LayoutComposer. 'heading' => false: the page has its own title. 'side': a side menu. --}}
@include('partials.head', ['title' => $title])
<body>
<a class="skip-link" href="#main">{{ __('app.skip') }}</a>
@include('partials.topbar')
@include('partials.drawer')
<main id="main" class="app-main">
  @include('partials.flash')
  @isset($side)
  <div class="with-side">
  <aside class="with-side__nav">@include('partials.side')</aside>
  <div class="with-side__content">
  @endisset
  @if ($heading ?? true)
  <div class="page-head">
    <h1 class="page-head__title">{{ $title }}</h1>
    @hasSection('actions')
    <div class="page-head__actions">@yield('actions')</div>
    @endif
  </div>
  @endif
  @yield('content')
  @isset($side)</div></div>@endisset
</main>
<footer class="app-footer">
  <span class="brand brand--sm">@include('partials.brand')</span>
  <span>© {{ date('Y') }} {{ __('footer.rights') }}</span>
  <span class="text-body-secondary">{{ __('footer.template') }}</span>
  @if ($source = config('splearn.source_url'))
  <a class="app-footer__source" href="{{ $source }}" rel="noopener"><i class="bi bi-code-slash" aria-hidden="true"></i> {{ __('footer.source') }}</a>
  @endif
</footer>
@include('partials.scripts')
</body>
</html>

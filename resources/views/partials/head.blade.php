@php($scheme = $theme?->scheme() ?? 'dark')
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-bs-theme="{{ $scheme }}"@if ($theme) data-site-theme="{{ $theme->id }}"@endif @if (save_data()) data-save-data @endif>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>{{ $title }} · {{ config('splearn.name') }}</title>
  <meta name="theme-color" content="{{ $theme?->color() ?? '#0B1120' }}">
  <meta name="csrf" content="{{ csrf_token() }}">
  <meta name="app-base" content="{{ request()->getBasePath() }}/">
  @auth<meta name="user" content="{{ auth()->id() }}">@endauth

  <link rel="manifest" href="{{ route('manifest') }}">
  <link rel="apple-touch-icon" href="{{ shared_asset('img/icon-192.png') }}">
  <link rel="icon" href="{{ $theme?->asset('favicon') ?? shared_asset('img/favicon.svg') }}">

  {{-- Light or dark before the first paint: saved choice, then the system, then the theme's default --}}
  <script>
    (function () {
      var t = localStorage.getItem('theme') ||
        (matchMedia('(prefers-color-scheme: light)').matches ? 'light' :
         matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : '{{ $scheme }}');
      document.documentElement.setAttribute('data-bs-theme', t);
    })();
  </script>

  @unless (save_data())
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Rajdhani:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  @endunless
  <link href="{{ shared_asset('vendor/bootstrap/bootstrap.min.css') }}" rel="stylesheet">
  <link href="{{ shared_asset('vendor/bootstrap-icons/bootstrap-icons.min.css') }}" rel="stylesheet">
  <link href="{{ shared_asset('css/app.css') }}" rel="stylesheet">
  @foreach ([...(save_data() ? [] : $theme?->fonts() ?? []), ...($theme?->styles() ?? [])] as $href)
  <link href="{{ $href }}" rel="stylesheet">
  @endforeach
  @stack('styles')
</head>

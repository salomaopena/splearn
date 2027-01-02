@extends('layouts.guest', ['title' => __('auth.login_title')])
@section('before')<p class="auth__lead">{{ __('auth.login_lead') }}</p>@endsection
@section('content')
<form method="post" action="{{ route('login') }}" class="auth__form" novalidate>
  @csrf
  <x-field name="email" type="email" :label="__('auth.email')" autocomplete="username" inputmode="email" required autofocus />
  <x-field name="password" type="password" :label="__('auth.password')" autocomplete="current-password" required />
  <div class="auth__row"><a href="{{ route('password.request') }}">{{ __('auth.forgot_link') }}</a></div>
  <button class="btn btn-grad auth__submit" type="submit">{{ __('auth.login_btn') }}</button>
</form>
@if (config('splearn.allow_registration'))
<p class="auth__switch">{{ __('auth.no_account') }} <a href="{{ route('register') }}">{{ __('auth.register_link') }}</a></p>
@endif
@endsection

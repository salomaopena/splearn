@extends('layouts.guest', ['title' => __('auth.register_title')])
@section('before')<p class="auth__lead">{{ __('auth.register_lead') }}</p>@endsection
@section('content')
<form method="post" action="{{ route('register') }}" class="auth__form" novalidate>
  @csrf
  <x-field name="name" :label="__('auth.name')" autocomplete="name" maxlength="120" required autofocus />
  <x-field name="email" type="email" :label="__('auth.email')" autocomplete="email" inputmode="email" maxlength="190" required />
  <x-field name="password" type="password" :label="__('auth.password')" :hint="__('auth.password_hint')" autocomplete="new-password" required />
  <x-field name="password_confirmation" type="password" :label="__('auth.password_confirm')" autocomplete="new-password" required />
  <button class="btn btn-grad auth__submit" type="submit">{{ __('auth.register_btn') }}</button>
</form>
<p class="auth__switch">{{ __('auth.have_account') }} <a href="{{ route('login') }}">{{ __('auth.login_link') }}</a></p>
@endsection

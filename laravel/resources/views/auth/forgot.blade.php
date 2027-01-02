@extends('layouts.guest', ['title' => __('auth.forgot_title')])
@section('before')<p class="auth__lead">{{ __('auth.forgot_lead') }}</p>@endsection
@section('content')
<form method="post" action="{{ route('password.email') }}" class="auth__form" novalidate>
  @csrf
  <x-field name="email" type="email" :label="__('auth.email')" autocomplete="email" inputmode="email" required autofocus />
  <button class="btn btn-grad auth__submit" type="submit">{{ __('auth.forgot_btn') }}</button>
</form>
<p class="auth__switch"><a href="{{ route('login') }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>{{ __('auth.back_login') }}</a></p>
@endsection

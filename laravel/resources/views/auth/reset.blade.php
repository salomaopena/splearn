@extends('layouts.guest', ['title' => __('auth.reset_title')])
@section('content')
@if (! $valid)
<x-flash type="warning">{{ __('auth.reset_invalid') }}</x-flash>
<a class="btn btn-grad auth__submit" href="{{ route('password.request') }}">{{ __('auth.forgot_btn') }}</a>
@else
<form method="post" action="{{ route('password.update') }}" class="auth__form" novalidate>
  @csrf
  <input type="hidden" name="token" value="{{ $token }}">
  <input type="hidden" name="email" value="{{ $email }}" autocomplete="username">
  <x-field name="password" type="password" :label="__('auth.password')" :hint="__('auth.password_hint')" autocomplete="new-password" required autofocus />
  <x-field name="password_confirmation" type="password" :label="__('auth.password_confirm')" autocomplete="new-password" required />
  <button class="btn btn-grad auth__submit" type="submit">{{ __('auth.reset_btn') }}</button>
</form>
@endif
@endsection

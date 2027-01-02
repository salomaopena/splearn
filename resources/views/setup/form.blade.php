@extends('layouts.guest', ['title' => __('setup.title')])
@php($is = fn (string $name) => in_array($name, $fixed, true))
@php($hint = fn (string $name, ?string $text = null) => $is($name) ? __('setup.fixed') : $text)
@section('before')<p class="auth__lead">{{ __('setup.lead') }}</p>@endsection
@section('content')
<details class="setup-checks" @unless ($ready) open @endunless>
  <summary><i class="bi {{ $ready ? 'bi-check-circle' : 'bi-x-octagon' }}" aria-hidden="true"></i> {{ __($ready ? 'setup.req_ok' : 'setup.req_bad') }}</summary>
  <ul>
    @foreach ($checks as [$label, $ok, $detail])
    <li class="{{ $ok ? 'is-ok' : 'is-bad' }}"><i class="bi {{ $ok ? 'bi-check2' : 'bi-x-lg' }}" role="img" aria-label="{{ __($ok ? 'setup.ok' : 'setup.missing') }}"></i> <span>{{ __($label) }} <code>{{ $detail }}</code></span></li>
    @endforeach
  </ul>
</details>
@if (! $ready)
<a class="btn btn-grad auth__submit" href="{{ url('install') }}/">{{ __('setup.retry') }}</a>
@else
<form method="post" action="{{ url('install') }}/" class="auth__form" novalidate>
  @csrf
  <h2 class="setup-step">{{ __('setup.step_db') }}</h2>
  <x-field name="db_name" :label="__('setup.f_db_name')" :value="$value['db_name']" :hint="$hint('db_name', __('setup.hint_db'))" autocapitalize="none" required :disabled="$is('db_name')" />
  <x-field name="db_user" :label="__('setup.f_db_user')" :value="$value['db_user']" :hint="$hint('db_user')" autocapitalize="none" autocomplete="off" required :disabled="$is('db_user')" />
  <x-field name="db_pass" type="password" :label="__('setup.f_db_pass')" :hint="$hint('db_pass')" autocomplete="off" :disabled="$is('db_pass')" />
  <div class="setup-pair">
    <x-field name="db_host" :label="__('setup.f_db_host')" :value="$value['db_host']" :hint="$hint('db_host')" autocapitalize="none" required :disabled="$is('db_host')" />
    <x-field name="db_port" :label="__('setup.f_db_port')" :value="$value['db_port']" :hint="$hint('db_port')" inputmode="numeric" required :disabled="$is('db_port')" />
  </div>
  <h2 class="setup-step">{{ __('setup.step_school') }}</h2>
  <x-field name="school" :label="__('setup.f_school')" :value="$value['school']" maxlength="120" required />
  <x-field name="url" type="url" :label="__('setup.f_url')" :value="$value['url']" :hint="__('setup.hint_url')" required />
  <h2 class="setup-step">{{ __('setup.step_admin') }}</h2>
  <x-field name="name" :label="__('setup.f_name')" autocomplete="name" maxlength="120" required />
  <x-field name="email" type="email" :label="__('setup.f_email')" autocomplete="username" required />
  <x-field name="password" type="password" :label="__('setup.f_password')" :hint="__('setup.hint_password')" autocomplete="new-password" required />
  <button class="btn btn-grad auth__submit" type="submit">{{ __('setup.install_btn') }}</button>
</form>
@endif
@endsection

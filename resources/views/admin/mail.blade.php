@extends('layouts.app', ['title' => __('mail.admin_title')])
@push('styles')
<link href="{{ shared_asset('css/admin.css') }}" rel="stylesheet">
@endpush
@section('content')
<p class="text-body-secondary">{{ __('mail.admin_intro') }}</p>
@unless (config('splearn.public_url'))
<x-flash type="warning">{{ __('mail.no_public_url') }}</x-flash>
@endunless
<div class="row g-3">
  <div class="col-lg-6">
    <section class="panel panel__body h-100">
      <h2 class="panel__title mb-3"><i class="bi bi-gear" aria-hidden="true"></i> {{ __('mail.current') }}</h2>
      <ul class="facts">
        <li><span>{{ __('mail.driver') }}</span><strong><code>{{ $driver }}</code></strong></li>
        <li><span>{{ __('mail.from') }}</span><strong>{{ $from['name'] }} &lt;{{ $from['address'] }}&gt;</strong></li>
        @if ($driver === 'smtp')
        <li><span>{{ __('mail.server') }}</span><strong><code>{{ $smtp['host'] }}:{{ $smtp['port'] }}</code></strong></li>
        <li><span>{{ __('mail.user') }}</span><strong>{{ $smtp['username'] ?? '—' }}</strong></li>
        <li><span>{{ __('mail.password') }}</span><strong>{{ __($smtp['password'] ? 'mail.password_set' : 'mail.password_missing') }}</strong></li>
        @endif
      </ul>
      <p class="text-body-secondary mt-3 mb-0">{{ __("mail.driver_$driver") }}</p>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel panel__body h-100">
      <h2 class="panel__title mb-3"><i class="bi bi-send" aria-hidden="true"></i> {{ __('mail.test_title') }}</h2>
      <form method="post" action="{{ route('admin.mail.test') }}" class="mail-test">
        @csrf
        <x-field name="to" type="email" :label="__('mail.test_to')" :value="auth()->user()->email" required />
        <button class="btn btn-grad"><i class="bi bi-send me-1" aria-hidden="true"></i>{{ __('mail.test_send') }}</button>
      </form>
    </section>
  </div>
</div>
@if ($driver === 'log')
<section class="panel mt-3">
  <div class="panel__head"><h2 class="panel__title"><i class="bi bi-journal-text" aria-hidden="true"></i> {{ __('mail.log_title') }}</h2><code>storage/logs/mail.log</code></div>
  @if (! $logged)
  <p class="panel__body text-body-secondary mb-0">{{ __('mail.log_empty') }}</p>
  @else
  <ul class="notif-list">
    @foreach ($logged as $m)
    <li class="notif"><span class="notif__icon" aria-hidden="true"><i class="bi bi-envelope"></i></span><span class="notif__text">{{ $m['subject'] }} → {{ $m['to'] }}</span><time class="notif__time">{{ $m['at'] }}</time></li>
    @endforeach
  </ul>
  @endif
</section>
@endif
@endsection

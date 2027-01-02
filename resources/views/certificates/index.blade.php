@extends('layouts.app', ['title' => __('cert.mine')])
@section('content')
<p class="text-body-secondary">{{ __('cert.mine_intro') }}</p>
@if ($certificates->isEmpty())
<x-empty class="mb-3" icon="bi-award" :title="__('cert.none_title')" :text="__('cert.none_text')" />
@else
<ul class="cert-list">
  @foreach ($certificates as $c)
  @php($revoked = $c->revoked_at !== null)
  <li @class(['panel', 'cert-card', 'is-revoked' => $revoked])>
    <span class="cert-card__icon" aria-hidden="true"><i class="bi {{ $revoked ? 'bi-x-octagon' : 'bi-award' }}"></i></span>
    <div class="cert-card__body">
      <h2 class="cert-card__title">{{ $c->title() }}</h2>
      <p class="cert-card__meta">
        <span>{{ __('cert.issued_on', ['date' => fmt_date($c->issued_at)]) }}</span>
        <span>{{ __('course.hours', ['n' => fmt_number($c->hours)]) }}</span>
        <code>{{ $c->formattedCode() }}</code>
        @if ($revoked)<span class="tag tag--warn">{{ __('cert.revoked_tag') }}</span>@endif
      </p>
    </div>
    <a class="btn btn-sm {{ $revoked ? 'btn-ghost' : 'btn-grad' }}" href="{{ route('certificate.show', ['code' => $c->formattedCode()]) }}"><i class="bi bi-eye me-1" aria-hidden="true"></i>{{ __('cert.open') }}<span class="visually-hidden">: {{ $c->title() }}</span></a>
  </li>
  @endforeach
</ul>
@endif
<section class="panel panel__body cert-check">
  <h2 class="panel__title"><i class="bi bi-patch-question" aria-hidden="true"></i> {{ __('cert.verify_title') }}</h2>
  <p class="text-body-secondary">{{ __('cert.verify_intro') }}</p>
  <form method="get" action="{{ route('certificate.show') }}" class="cert-check__form">
    <label class="visually-hidden" for="cert-code">{{ __('cert.code') }}</label>
    <input class="form-control" id="cert-code" name="c" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" maxlength="20" required>
    <button class="btn btn-ghost" type="submit">{{ __('cert.verify') }}</button>
  </form>
</section>
@endsection

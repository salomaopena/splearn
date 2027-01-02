@extends('reports.layout')
@section('report')
<p class="page-sub">{{ __('risk.intro') }}</p>
@if (! $risk)
<x-empty icon="bi-emoji-smile" :title="__('risk.none_title')" :text="__('risk.none')" />
@else
<ul class="risk-list">
  @foreach ($risk as $r)
  @php($s = $r['student'])
  @php($sent = in_array($s->id, $reminded, true))
  <li class="panel risk-card risk-card--{{ $r['level'] }}">
    <div class="risk-card__who">
      <x-avatar :user="$s" />
      <div><strong>{{ $s->name }}</strong><small>{{ $s->email }} · {{ __('report.idle_line', ['date' => $s->last_at ? fmt_date(new DateTimeImmutable($s->last_at)) : __('report.never'), 'p' => $s->progress]) }}</small></div>
      <x-risk-tag :level="$r['level']" />
    </div>
    <ul class="risk-card__reasons">@foreach ($r['reasons'] as $reason)<li>{{ $reason }}</li>@endforeach</ul>
    <form method="post" action="{{ route('reports.remind', [$course->slug, $s->id]) }}" class="risk-card__actions">
      @csrf
      <button class="btn btn-sm btn-ghost" @disabled($sent)><i class="bi {{ $sent ? 'bi-check2' : 'bi-send' }} me-1" aria-hidden="true"></i>{{ __($sent ? 'risk.reminded_today' : 'risk.remind') }}<span class="visually-hidden">: {{ $s->name }}</span></button>
      <a class="btn btn-sm btn-ghost" href="mailto:{{ rawurlencode($s->email) }}"><i class="bi bi-envelope me-1" aria-hidden="true"></i>{{ __('risk.write') }}</a>
    </form>
  </li>
  @endforeach
</ul>
<p class="text-body-secondary mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ __('risk.rules') }}</p>
@endif
@endsection

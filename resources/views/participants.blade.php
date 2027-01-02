@extends('layouts.app', ['title' => __('tab.participants')])
@push('styles')
<link href="{{ shared_asset('css/admin.css') }}" rel="stylesheet">
@endpush
@php($mode = $course->enrollmentMode())
@section('content')
@if (session('warning'))
<x-flash type="warning">{{ session('warning') }}</x-flash>
@endif
@error('csv')
<x-flash type="danger">{{ $message }}</x-flash>
@enderror
<x-flash :icon="['open' => 'bi-unlock', 'approval' => 'bi-person-check', 'closed' => 'bi-lock'][$mode]" class="enroll-mode">{{ __("participants.mode_$mode") }}</x-flash>

@if ($pending->isNotEmpty())
<section class="panel mb-3" aria-labelledby="pending-h">
  <div class="panel__head">
    <h2 class="panel__title" id="pending-h"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('participants.pending_title') }} <span class="counter">{{ $pending->count() }}</span></h2>
    @if ($manage && $pending->count() > 1)
    <form method="post" action="{{ route('participants.approve-all', $course->slug) }}">@csrf <button class="btn btn-sm btn-ghost"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>{{ __('participants.approve_all') }}</button></form>
    @endif
  </div>
  <ul class="people-list">
    @foreach ($pending as $p)
    <li class="people-item">
      <x-avatar :user="$p" />
      <span class="people-item__who"><strong>{{ $p->name }}</strong><small>{{ $p->email }} · {{ __('participants.asked_on', ['date' => fmt_date(new DateTimeImmutable($p->asked_at))]) }}</small></span>
      @if ($manage)
      <div class="people-item__actions">
        <form method="post" action="{{ route('participants.approve', [$course->slug, $p->id]) }}">@csrf @method('put') <button class="btn btn-sm btn-grad"><i class="bi bi-check2 me-1" aria-hidden="true"></i>{{ __('participants.approve') }}<span class="visually-hidden">: {{ $p->name }}</span></button></form>
        <form method="post" action="{{ route('participants.destroy', [$course->slug, $p->id]) }}">@csrf @method('delete') <button class="btn btn-sm btn-ghost">{{ __('participants.reject') }}<span class="visually-hidden">: {{ $p->name }}</span></button></form>
      </div>
      @endif
    </li>
    @endforeach
  </ul>
</section>
@endif

@if ($manage)
<details class="panel mb-3 people-add" @if (! $total) open @endif>
  <summary><i class="bi bi-person-plus" aria-hidden="true"></i> {{ __('participants.add_title') }}</summary>
  <form method="post" action="{{ route('participants.store', $course->slug) }}" class="people-add__form">
    @csrf
    <label class="people-add__label" for="emails">{{ __('participants.add_label') }}</label>
    <textarea class="form-control admin-select" id="emails" name="emails" rows="3" required placeholder="ana@escola.ao, miguel@escola.ao" aria-describedby="emails-hint"></textarea>
    <small class="text-body-secondary" id="emails-hint">{{ __('participants.add_hint') }}</small>
    <button class="btn btn-grad"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>{{ __('participants.add') }}</button>
  </form>
</details>
<details class="panel mb-3 people-add">
  <summary><i class="bi bi-filetype-csv" aria-hidden="true"></i> {{ __('participants.import_title') }}</summary>
  <form method="post" action="{{ route('participants.import', $course->slug) }}" class="people-add__form" enctype="multipart/form-data">
    @csrf
    <p class="text-body-secondary mb-0">{{ __($creates ? 'participants.import_intro_create' : 'participants.import_intro') }}</p>
    <label class="people-add__label" for="csv">{{ __('participants.import_file') }}</label>
    <input class="form-control admin-select" type="file" id="csv" name="csv" accept=".csv,.txt,text/csv,text/plain">
    <label class="people-add__label" for="rows">{{ __('participants.import_paste') }}</label>
    <textarea class="form-control admin-select" id="rows" name="rows" rows="4" placeholder="Ana Ventura;ana@escola.ao&#10;Miguel Kiala;miguel@escola.ao"></textarea>
    <button class="btn btn-grad"><i class="bi bi-upload me-1" aria-hidden="true"></i>{{ __('participants.import') }}</button>
  </form>
</details>
@endif

<form method="get" class="admin-filter" role="search">
  <div class="search search--admin">
    <i class="bi bi-search" aria-hidden="true"></i>
    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('participants.search') }}" aria-label="{{ __('participants.search') }}">
  </div>
  <span class="admin-count">{{ __('participants.count', ['n' => fmt_number($total)]) }}</span>
</form>

@if ($students->isEmpty())
<div class="panel empty"><span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span><p>{{ __($search !== '' ? 'admin.empty' : 'participants.none') }}</p></div>
@else
<div class="panel user-table people-table" role="table" aria-label="{{ __('tab.participants') }}">
  <div class="user-row user-row--head" role="row">
    @foreach (['admin.col_user', 'participants.col_progress', 'participants.col_since', 'admin.col_last'] as $head)<span role="columnheader">{{ __($head) }}</span>@endforeach
    <span role="columnheader"><span class="visually-hidden">{{ __('participants.remove') }}</span></span>
  </div>
  @foreach ($students as $s)
  @php($certificate = $certificates[$s->id] ?? null)
  <div class="user-row" role="row">
    <span class="user-cell user-cell--who" role="cell">
      <x-avatar :user="$s" />
      <span>
        <strong>{{ $s->name }}</strong><small>{{ $s->email }}{{ $s->isActive() ? '' : ' · '.__('admin.status_disabled') }}</small>
        @if ($certificate)
        <a class="tag {{ $certificate->revoked_at ? 'tag--warn' : 'tag--primary' }} people-cert" href="{{ route('certificate.show', ['code' => $certificate->formattedCode()]) }}"><i class="bi bi-award" aria-hidden="true"></i> {{ __($certificate->revoked_at ? 'cert.revoked_tag' : 'cert.tag') }}</a>
        @endif
      </span>
    </span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('participants.col_progress') }}</span>
      <span class="people-progress"><span class="bar" aria-hidden="true"><span style="width: {{ $s->progress }}%"></span></span><small>{{ $s->done }}/{{ count($course->lessonIds()) }} · {{ $s->progress }}%</small></span>
    </span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('participants.col_since') }}</span>{{ fmt_date(new DateTimeImmutable($s->enrolled_at)) }}</span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('admin.col_last') }}</span>{{ $s->last_at ? fmt_date(new DateTimeImmutable($s->last_at)) : '—' }}</span>
    <span class="user-cell user-cell--save" role="cell">
      @if ($manage)
      @if ($certificate?->revoked_at)
      <form method="post" action="{{ route('participants.restore', [$course->slug, $s->id]) }}">@csrf @method('put') <button class="btn btn-sm btn-ghost people-remove">{{ __('cert.restore') }}<span class="visually-hidden">: {{ $s->name }}</span></button></form>
      @elseif ($certificate)
      <form method="post" action="{{ route('participants.revoke', [$course->slug, $s->id]) }}" data-confirm="{{ __('cert.confirm_revoke', ['name' => $s->name]) }}">@csrf @method('delete') <button class="btn btn-sm btn-ghost people-remove">{{ __('cert.revoke') }}<span class="visually-hidden">: {{ $s->name }}</span></button></form>
      @endif
      <form method="post" action="{{ route('participants.destroy', [$course->slug, $s->id]) }}" data-confirm="{{ __('participants.confirm_remove', ['name' => $s->name]) }}">@csrf @method('delete') <button class="btn btn-sm btn-ghost people-remove">{{ __('participants.remove') }}<span class="visually-hidden">: {{ $s->name }}</span></button></form>
      @endif
    </span>
  </div>
  @endforeach
</div>
@endif
@endsection

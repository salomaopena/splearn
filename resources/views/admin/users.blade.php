@extends('layouts.app', ['title' => __('admin.users_title')])
@push('styles')
<link href="{{ shared_asset('css/admin.css') }}" rel="stylesheet">
@endpush
@section('content')
<details class="panel mb-3 people-add" @if ($errors->hasAny(['name', 'email'])) open @endif>
  <summary><i class="bi bi-person-plus" aria-hidden="true"></i> {{ __('admin.create_title') }}</summary>
  <form method="post" action="{{ route('admin.users.store') }}" class="people-add__form">
    @csrf
    <p class="text-body-secondary mb-0">{{ __('admin.create_intro') }}</p>
    <div class="people-add__grid">
      <x-field name="name" :label="__('auth.name')" maxlength="120" autocomplete="off" required />
      <x-field name="email" type="email" :label="__('auth.email')" maxlength="190" autocomplete="off" required />
      <div class="field">
        <label class="field__label" for="f_role">{{ __('admin.col_role') }}</label>
        <select class="form-select admin-select" id="f_role" name="role">
          @foreach ($roles as $r)<option value="{{ $r }}" @selected($r === old('role', 'student'))>{{ __("role.$r") }}</option>@endforeach
        </select>
      </div>
    </div>
    <button class="btn btn-grad"><i class="bi bi-person-plus me-1" aria-hidden="true"></i>{{ __('admin.create') }}</button>
  </form>
</details>

<form class="admin-filter" method="get" role="search">
  <div class="search search--admin">
    <i class="bi bi-search" aria-hidden="true"></i>
    <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('admin.search') }}" aria-label="{{ __('admin.search') }}">
  </div>
  <select class="form-select admin-select" name="role" aria-label="{{ __('admin.col_role') }}" onchange="this.form.submit()">
    <option value="">{{ __('admin.all_roles') }}</option>
    @foreach ($roles as $r)<option value="{{ $r }}" @selected($r === $role)>{{ __("role.$r") }}</option>@endforeach
  </select>
  <span class="admin-count">{{ __('admin.count', ['n' => fmt_number($users->total())]) }}</span>
</form>

@if ($users->isEmpty())
<div class="panel empty"><span class="empty__icon"><i class="bi bi-people" aria-hidden="true"></i></span><p>{{ __('admin.empty') }}</p></div>
@else
{{-- A table on wide screens, cards on phones (admin.css) --}}
<div class="panel user-table" role="table" aria-label="{{ __('admin.users_title') }}">
  <div class="user-row user-row--head" role="row">
    @foreach (['admin.col_user', 'admin.col_role', 'admin.col_status', 'admin.col_last'] as $head)<span role="columnheader">{{ __($head) }}</span>@endforeach
    <span role="columnheader"><span class="visually-hidden">{{ __('admin.save') }}</span></span>
  </div>
  @foreach ($users as $u)
  @php($self = $u->is(auth()->user()))
  <form class="user-row" role="row" method="post" action="{{ route('admin.users.update', $u) }}">
    @csrf @method('put')
    <span class="user-cell user-cell--who" role="cell"><x-avatar :user="$u" /><span><strong>{{ $u->name }}{{ $self ? ' · '.__('admin.you') : '' }}</strong><small>{{ $u->email }}</small></span></span>
    <label class="user-cell" role="cell"><span class="user-cell__label">{{ __('admin.col_role') }}</span>
      <select class="form-select admin-select" name="role" @disabled($self)>
        @foreach ($roles as $r)<option value="{{ $r }}" @selected($r === $u->role)>{{ __("role.$r") }}</option>@endforeach
      </select>
    </label>
    <label class="user-cell" role="cell"><span class="user-cell__label">{{ __('admin.col_status') }}</span>
      <select class="form-select admin-select" name="status" @disabled($self)>
        @foreach (['active', 'disabled'] as $s)<option value="{{ $s }}" @selected($s === $u->status)>{{ __("admin.status_$s") }}</option>@endforeach
      </select>
    </label>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('admin.col_last') }}</span>{{ $u->last_login_at ? fmt_date($u->last_login_at) : __('admin.never') }}</span>
    <span class="user-cell user-cell--save" role="cell"><button class="btn btn-sm btn-ghost" @disabled($self)>{{ __('admin.save') }}<span class="visually-hidden">: {{ $u->name }}</span></button></span>
  </form>
  @endforeach
</div>
<x-pager :items="$users" />
@endif
@endsection

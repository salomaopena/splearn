@extends('layouts.app', ['title' => __('notif.title')])
@if ($items->contains('read', false))
@section('actions')
<form method="post" action="{{ route('notifications.read') }}">
  @csrf
  <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>{{ __('notif.mark_all') }}</button>
</form>
@endsection
@endif
@section('content')
@if ($items->isEmpty())
<div class="panel empty">
  <span class="empty__icon"><i class="bi bi-bell" aria-hidden="true"></i></span>
  <h2>{{ __('notif.none_title') }}</h2>
  <p>{{ __('notif.none_text') }}</p>
</div>
@else
<ul class="panel notif-list">
  @foreach ($items as $n)
  <li @class(['notif', 'is-unread' => ! $n['read']])>
    <span class="notif__icon" aria-hidden="true"><i class="bi {{ $n['icon'] }}"></i></span>
    <a class="notif__text" href="{{ route('notifications.open', $n['id']) }}">@unless ($n['read'])<span class="visually-hidden">{{ __('notif.unread') }}: </span>@endunless{{ $n['text'] }}</a>
    <time class="notif__time" datetime="{{ $n['at']->format('c') }}">{{ fmt_date($n['at']) }} · {{ $n['at']->format('H:i') }}</time>
  </li>
  @endforeach
</ul>
<p class="text-body-secondary mt-3"><i class="bi bi-envelope me-1" aria-hidden="true"></i>{{ __('notif.email_note') }} <a href="{{ route('profile.show') }}">{{ __('user.profile') }}</a></p>
@endif
@endsection

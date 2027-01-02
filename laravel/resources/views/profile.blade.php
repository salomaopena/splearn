@extends('layouts.app', ['title' => __('user.profile')])
@section('content')
@php($me = auth()->user())
@php($photo = App\Support\Avatar::url($me))
<div class="profile">
  <section class="panel panel__body profile__card" aria-labelledby="p-details">
    <div class="profile__who">
      <x-avatar :user="$me" class="avatar--lg" />
      <div>
        <h2 class="panel__title" id="p-details">{{ $me->name }}</h2>
        <span class="role-badge role-badge--{{ $me->role }}">{{ __('role.'.$me->role) }}</span>
        <small class="d-block text-body-secondary">{{ __('profile.since', ['date' => fmt_date($me->created_at)]) }}</small>
      </div>
    </div>
    <div class="profile__photo">
      <form method="post" action="{{ route('profile.photo') }}" enctype="multipart/form-data" class="d-flex flex-wrap gap-2">
        @csrf
        <label class="btn btn-sm btn-ghost" for="p-photo"><i class="bi bi-camera me-1" aria-hidden="true"></i>{{ __($photo ? 'avatar.change' : 'avatar.add') }}</label>
        <input class="visually-hidden" type="file" id="p-photo" name="photo" accept="image/jpeg,image/png,image/webp">
        <button class="btn btn-sm btn-grad" type="submit" id="p-photo-send">{{ __('avatar.upload') }}</button>
      </form>
      @if ($photo)
      <form method="post" action="{{ route('profile.photo.destroy') }}" data-confirm="{{ __('avatar.confirm_delete') }}">
        @csrf @method('delete')
        <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>{{ __('avatar.delete') }}</button>
      </form>
      @endif
      <small class="text-body-secondary">{{ __('avatar.hint') }}</small>
    </div>
    <form method="post" action="{{ route('profile.update') }}" class="profile__form" novalidate>
      @csrf @method('put')
      <x-field name="name" :label="__('auth.name')" :value="$me->name" required maxlength="120" autocomplete="name" />
      <x-field name="email" type="email" :label="__('auth.email')" :value="$me->email" required maxlength="190" autocomplete="email" data-original="{{ $me->email }}" />
      <div data-email-current>
        <x-field name="current" type="password" :label="__('profile.current_for_email')" autocomplete="current-password" />
      </div>
      <div>
        <label class="form-label" for="p-lang">{{ __('profile.lang') }}</label>
        <select class="form-select" id="p-lang" name="lang" aria-describedby="p-lang-hint">
          @foreach (config('splearn.languages') as $code => $label)
          <option value="{{ $code }}" @selected(($me->lang ?? app()->getLocale()) === $code)>{{ __('profile.lang_'.$code) }}</option>
          @endforeach
        </select>
        <small class="text-body-secondary" id="p-lang-hint">{{ __('profile.lang_hint') }}</small>
      </div>
      <button class="btn btn-grad" type="submit"><i class="bi bi-check2 me-1" aria-hidden="true"></i>{{ __('profile.save') }}</button>
    </form>
  </section>

  <section class="panel panel__body profile__card" aria-labelledby="p-notify">
    <h2 class="panel__title" id="p-notify"><i class="bi bi-bell" aria-hidden="true"></i> {{ __('notif.title') }}</h2>
    <form method="post" action="{{ route('profile.notifications') }}" class="profile__form">
      @csrf @method('put')
      <label class="profile__switch form-switch" for="p-notify-email">
        <input class="form-check-input" type="checkbox" role="switch" id="p-notify-email" name="notify_email" value="1" @checked($me->notify_email)>
        <span><strong>{{ __('profile.notify_email') }}</strong><small>{{ __('profile.notify_email_hint') }}</small></span>
      </label>
      <button class="btn btn-ghost" type="submit">{{ __('profile.save') }}</button>
    </form>
  </section>

  <section class="panel panel__body profile__card" aria-labelledby="p-device">
    <h2 class="panel__title" id="p-device"><i class="bi bi-phone" aria-hidden="true"></i> {{ __('offline.title') }}</h2>
    <p class="text-body-secondary">{{ __('offline.profile_text') }}</p>
    <a class="btn btn-ghost" href="{{ route('device') }}"><i class="bi bi-cloud-download me-1" aria-hidden="true"></i>{{ __('offline.open') }}</a>
  </section>

  <section class="panel panel__body profile__card" aria-labelledby="p-pass">
    <h2 class="panel__title" id="p-pass"><i class="bi bi-key" aria-hidden="true"></i> {{ __('profile.password_title') }}</h2>
    <form method="post" action="{{ route('profile.password') }}" class="profile__form" novalidate>
      @csrf @method('put')
      <x-field name="current_password" type="password" :label="__('profile.current')" required autocomplete="current-password" />
      <x-field name="password" type="password" :label="__('profile.new_password')" :hint="__('auth.password_hint')" required autocomplete="new-password" />
      <x-field name="password_confirmation" type="password" :label="__('auth.password_confirm')" required autocomplete="new-password" />
      <button class="btn btn-ghost" type="submit"><i class="bi bi-key me-1" aria-hidden="true"></i>{{ __('profile.change_password') }}</button>
    </form>
  </section>

  <section class="panel panel__body profile__card" aria-labelledby="p-data">
    <h2 class="panel__title" id="p-data"><i class="bi bi-download" aria-hidden="true"></i> {{ __('profile.data_title') }}</h2>
    <p class="text-body-secondary">{{ __('profile.data_text') }}</p>
    <a class="btn btn-ghost" href="{{ route('profile.data') }}"><i class="bi bi-filetype-json me-1" aria-hidden="true"></i>{{ __('profile.data_download') }}</a>
  </section>
</div>
@endsection
@push('scripts')
<script>
  // The photo is sent as soon as it is chosen; the button stays for browsers without JavaScript.
  (() => {
    const input = document.getElementById('p-photo'), send = document.getElementById('p-photo-send');
    send.hidden = true;
    input.addEventListener('change', () => { if (input.files.length) send.click(); });
  })();
  // The current password is only asked when the e-mail changes.
  (() => {
    const email = document.getElementById('f_email'), box = document.querySelector('[data-email-current]');
    const sync = () => { box.hidden = email.value.trim().toLowerCase() === email.dataset.original && !box.querySelector('.has-error'); };
    email.addEventListener('input', sync); sync();
  })();
</script>
@endpush

@extends('layouts.guest', ['title' => __('setup.done_title')])
@section('before')<p class="auth__lead">{{ __('setup.done_text') }}</p>@endsection
@section('content')
<x-flash type="danger" icon="bi-shield-exclamation" id="env-open" hidden>{{ __('setup.env_open') }}</x-flash>
<x-flash type="warning" icon="bi-folder-x">{{ __($development ? 'setup.dev_text' : 'setup.delete_text') }}</x-flash>
@if ($canDelete)
<form method="post" action="{{ route('install.destroy') }}" class="auth__form">
  @csrf @method('delete')
  <button class="btn btn-grad auth__submit" type="submit"><i class="bi bi-trash3" aria-hidden="true"></i> {{ __('setup.delete_btn') }}</button>
</form>
@else
<a class="btn btn-grad auth__submit" href="{{ route('login') }}">{{ __('setup.go_login') }}</a>
@endif
<script>
  // The passwords are in .env, one folder above public/: warn when this server hands it out.
  @json([url('/').'/.env', url('/').'/../.env']).forEach(function (address) {
    fetch(address, { method: 'HEAD', cache: 'no-store' })
      .then(function (r) { if (r.ok) document.getElementById('env-open').hidden = false; }).catch(function () {});
  });
</script>
@endsection

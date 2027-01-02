{{-- "On this device": lessons kept for offline use, the space they take, progress not sent yet and the data saver.
     All of it lives in the browser: the script below draws the list from localStorage and the browser's caches. --}}
@extends('layouts.app', ['title' => __('offline.title')])
@section('content')
<p class="text-body-secondary">{{ __('offline.intro') }}</p>
<div class="device">
  <section class="panel panel__body device__card" aria-labelledby="d-saver">
    <h2 class="panel__title" id="d-saver"><i class="bi bi-speedometer" aria-hidden="true"></i> {{ __('offline.saver_title') }}</h2>
    <label class="profile__switch form-switch" for="d-save-data">
      <input class="form-check-input" type="checkbox" role="switch" id="d-save-data" data-save-data-toggle>
      <span><strong>{{ __('offline.saver_label') }}</strong><small>{{ __('offline.saver_hint') }}</small></span>
    </label>
  </section>

  <section class="panel device__card" aria-labelledby="d-saved">
    <div class="panel__head">
      <h2 class="panel__title" id="d-saved"><i class="bi bi-cloud-check" aria-hidden="true"></i> {{ __('offline.saved_title') }}</h2>
      <small class="text-body-secondary" id="d-usage" data-text="{{ __('offline.usage') }}"></small>
    </div>
    <ul class="notif-list" id="d-list" data-remove="{{ __('offline.remove') }}"></ul>
    <p class="panel__body text-body-secondary mb-0" id="d-empty" hidden>{{ __('offline.none') }}</p>
    <div class="panel__body pt-0" id="d-clear-box" hidden>
      <button class="btn btn-sm btn-ghost" type="button" id="d-clear"><i class="bi bi-trash3 me-1" aria-hidden="true"></i>{{ __('offline.clear') }}</button>
    </div>
  </section>

  <section class="panel panel__body device__card" aria-labelledby="d-sync">
    <h2 class="panel__title" id="d-sync"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> {{ __('offline.sync_title') }}</h2>
    <p class="mb-0" id="d-queue" data-none="{{ __('offline.sync_none') }}" data-some="{{ __('offline.sync_some') }}"></p>
    <button class="btn btn-sm btn-ghost" type="button" id="d-sync-now" hidden><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>{{ __('offline.sync_now') }}</button>
  </section>

  <section class="panel panel__body device__card" aria-labelledby="d-install">
    <h2 class="panel__title" id="d-install"><i class="bi bi-phone" aria-hidden="true"></i> {{ __('offline.install_title') }}</h2>
    <p class="mb-0 text-body-secondary">{{ __('offline.install_text') }}</p>
    <button class="btn btn-sm btn-grad" type="button" id="d-install-btn" hidden><i class="bi bi-download me-1" aria-hidden="true"></i>{{ __('offline.install') }}</button>
  </section>
</div>
@endsection
@push('scripts')
<script>
  (function () {
    var byId = function (id) { return document.getElementById(id); };
    var list = byId('d-list');
    var mb = function (b) { return (Math.round(b / 104857.6) / 10).toLocaleString(document.documentElement.lang) + ' MB'; };

    function draw() {
      var saved = SP.offline.list(), keys = Object.keys(saved);
      list.innerHTML = '';
      keys.forEach(function (k) {
        var s = saved[k], li = document.createElement('li'), a = document.createElement('a'), small = document.createElement('small'), btn = document.createElement('button');
        li.className = 'notif';
        li.innerHTML = '<span class="notif__icon" aria-hidden="true"><i class="bi bi-play-btn"></i></span>';
        a.className = 'notif__text'; a.href = s.url; a.textContent = s.title;
        small.className = 'd-block text-body-secondary fw-normal'; small.textContent = s.course + (s.bytes ? ' · ' + mb(s.bytes) : '');
        a.appendChild(small);
        btn.type = 'button'; btn.className = 'btn btn-sm btn-ghost'; btn.textContent = list.dataset.remove;
        btn.addEventListener('click', function () { SP.offline.remove(k).then(draw); });
        li.appendChild(a); li.appendChild(btn); list.appendChild(li);
      });
      byId('d-empty').hidden = keys.length > 0;
      byId('d-clear-box').hidden = keys.length === 0;
      if (navigator.storage && navigator.storage.estimate) {
        navigator.storage.estimate().then(function (est) {
          var el = byId('d-usage');
          el.textContent = el.dataset.text.replace(':used', mb(est.usage || 0)).replace(':free', mb(Math.max(0, (est.quota || 0) - (est.usage || 0))));
        });
      }
      var n = SP.queued(), q = byId('d-queue');
      q.textContent = n ? q.dataset.some.replace(':n', n) : q.dataset.none;
      byId('d-sync-now').hidden = !n || !navigator.onLine;
    }
    byId('d-clear').addEventListener('click', function () { SP.offline.clear().then(draw); });
    byId('d-sync-now').addEventListener('click', function () { SP.flush().then(draw); });
    document.addEventListener('sp:synced', draw);
    draw();

    // "Install" button, where the browser offers it (Chrome, Edge and Samsung Internet on Android).
    var ask = null, install = byId('d-install-btn');
    window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); ask = e; install.hidden = false; });
    install.addEventListener('click', function () { if (ask) { ask.prompt(); ask = null; install.hidden = true; } });
  })();
</script>
@endpush

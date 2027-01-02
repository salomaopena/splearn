{{-- Public page of a certificate. Printing it (or "Save as PDF") gives an A4 landscape page. --}}
@php($app = config('splearn.name'))
@if ($certificate)
@php($code = $certificate->formattedCode())
@php($issued = fmt_date($certificate->issued_at))
@php($hours = fmt_number($certificate->hours))
@endif
@push('styles')
<meta name="robots" content="noindex">
<link href="{{ shared_asset('css/certificate.css') }}" rel="stylesheet">
@endpush
@include('partials.head', ['title' => $certificate ? __('cert.page_title', ['name' => $certificate->student_name]) : __('cert.verify_title')])
<body class="cert-page">
<header class="cert-bar">
  <a class="brand" href="{{ url('/') }}" aria-label="{{ $app }}">@include('partials.brand')</a>
  <div class="cert-bar__actions">
    @if ($valid)
    <button class="btn btn-grad" type="button" onclick="print()"><i class="bi bi-printer me-1" aria-hidden="true"></i>{{ __('cert.print') }}</button>
    @if ($owner && $badge)
    <a class="btn btn-ghost" href="{{ route('badges.download', ['code' => $code]) }}" download title="{{ __('badge.download_hint') }}"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>{{ __('badge.download') }}</a>
    @endif
    @endif
    @auth<a class="btn btn-ghost" href="{{ route('certificates.index') }}"><i class="bi bi-award me-1" aria-hidden="true"></i>{{ __('cert.mine') }}</a>@endauth
  </div>
</header>
<main class="cert-main" id="main">
@include('partials.flash')
@if ($certificate)
  <div class="flash flash--{{ $valid ? 'success' : 'danger' }} cert-status" role="status">
    <i class="bi {{ $valid ? 'bi-patch-check' : 'bi-x-octagon' }}" aria-hidden="true"></i>
    <span>{{ $valid ? __('cert.valid', ['date' => $issued]) : __('cert.revoked', ['date' => fmt_date($certificate->revoked_at)]) }}
      @if ($owner && $valid)<br><small>{{ __('cert.share_hint') }}</small>@endif
      @if ($badge)<br><small><a href="{{ route('badges.show', ['code' => $code]) }}" rel="alternate" type="application/ld+json">{{ __('badge.json_link') }}</a></small>@endif
    </span>
  </div>
  <article @class(['cert', 'cert--revoked' => ! $valid]) aria-label="{{ __('cert.kicker') }}">
    <div class="cert__frame">
      <div class="cert__top"><span class="cert__brand">@include('partials.brand')</span><span class="cert__institution">{{ config('splearn.institution') }}</span></div>
      <p class="cert__kicker">{{ __('cert.kicker') }}</p>
      <p class="cert__line">{{ __('cert.certifies') }}</p>
      <h1 class="cert__name">{{ $certificate->student_name }}</h1>
      <p class="cert__line">{{ __('cert.completed') }}</p>
      <h2 class="cert__course">{{ $certificate->title() }}</h2>
      <p class="cert__details">{{ __('cert.details', ['hours' => $hours, 'lessons' => $certificate->lessons, 'date' => $issued]) }}</p>
      <div class="cert__foot">
        <div class="cert__sign">
          @if ($certificate->instructor)
          <span class="cert__sign-name">{{ $certificate->instructor }}</span>
          <span class="cert__sign-role">{{ __('course.teacher') }}</span>
          @endif
        </div>
        <div class="cert__check">
          <div class="cert__verify">
            <span class="cert__code-label">{{ __('cert.code') }}</span>
            <span class="cert__code">{{ $code }}</span>
            <span class="cert__url">{{ __('cert.verify_at') }} {{ $certificate->publicUrl() }}</span>
          </div>
          {{ App\Support\QrCode::svg($certificate->publicUrl(), __('cert.qr_label'), 'cert__qr') }}
        </div>
      </div>
      @unless ($valid)<div class="cert__stamp" aria-hidden="true">{{ __('cert.stamp_revoked') }}</div>@endunless
    </div>
  </article>
  <dl class="cert-summary">
    <dt>{{ __('cert.s_name') }}</dt><dd>{{ $certificate->student_name }}</dd>
    <dt>{{ __('cert.s_course') }}</dt><dd>{{ $certificate->title() }}</dd>
    <dt>{{ __('course.workload') }}</dt><dd>{{ __('course.hours', ['n' => $hours]) }} · {{ __('course.lessons_n', ['n' => $certificate->lessons]) }}</dd>
    <dt>{{ __('cert.s_date') }}</dt><dd>{{ $issued }}</dd>
    <dt>{{ __('cert.code') }}</dt><dd><code>{{ $code }}</code></dd>
  </dl>
@else
  <section class="panel cert-verify">
    <span class="empty__icon"><i class="bi bi-patch-question" aria-hidden="true"></i></span>
    <h1>{{ __('cert.verify_title') }}</h1>
    @if ($typed !== '')<x-flash type="danger">{{ __('cert.not_found') }}</x-flash>@endif
    <p class="text-body-secondary">{{ __('cert.verify_intro') }}</p>
    <form method="get" action="{{ route('certificate.show') }}" class="cert-verify__form">
      <label class="visually-hidden" for="c">{{ __('cert.code') }}</label>
      <input class="form-control" id="c" name="c" value="{{ $typed }}" placeholder="XXXX-XXXX-XXXX" autocomplete="off" spellcheck="false" maxlength="20" required>
      <button class="btn btn-grad" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>{{ __('cert.verify') }}</button>
    </form>
  </section>
@endif
</main>
@include('partials.scripts')
</body>
</html>

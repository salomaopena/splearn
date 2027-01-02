@extends('reports.layout')
@section('report')
@if ($certificates->isEmpty())
<x-empty icon="bi-award" :title="__('report.certs_none_title')" :text="__($course->hasCertificate() ? 'report.certs_none_text' : 'cert.err_disabled')" />
@else
<div class="panel user-table" role="table" aria-label="{{ __('side.certificates') }}">
  <div class="user-row user-row--head report-certs" role="row">
    @foreach (['report.csv_name', 'cert.s_date', 'cert.code', 'admin.col_status'] as $head)<span role="columnheader">{{ __($head) }}</span>@endforeach
  </div>
  @foreach ($certificates as $c)
  <div class="user-row report-certs" role="row">
    <span class="user-cell user-cell--who" role="cell"><x-avatar :user="$c->user" /><strong>{{ $c->student_name }}</strong></span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('cert.s_date') }}</span>{{ fmt_date($c->issued_at) }}</span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('cert.code') }}</span><a href="{{ route('certificate.show', ['code' => $c->formattedCode()]) }}"><code>{{ $c->formattedCode() }}</code></a></span>
    <span class="user-cell" role="cell"><span class="user-cell__label">{{ __('admin.col_status') }}</span><span><span class="status status--{{ $c->revoked_at ? 'danger' : 'ok' }}">{{ __($c->revoked_at ? 'cert.revoked_tag' : 'report.cert_valid') }}</span></span></span>
  </div>
  @endforeach
</div>
@endif
@endsection

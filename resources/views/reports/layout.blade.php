{{-- Every report: side menu, period and CSV. Sections extend this page. --}}
@extends('layouts.app', ['title' => __("side.$section"), 'side' => [
    'label' => __('side.reports'),
    'items' => array_map(fn ($s) => ['label' => __("side.$s"), 'href' => route('reports.show', [$course->slug, $s]), 'active' => $s === $section], App\Http\Controllers\ReportController::SECTIONS),
]])
@push('styles')
<link href="{{ shared_asset('css/admin.css') }}" rel="stylesheet">
@endpush
@section('actions')
@if ($chart)
<div class="dropdown">
  <button class="btn btn-sm btn-ghost dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><span class="text-body-secondary">{{ __('period.label') }}:</span> {{ __("period.$period") }}</button>
  <ul class="dropdown-menu dropdown-menu-end">
    @foreach (array_keys(App\Http\Controllers\ReportController::PERIODS) as $p)
    <li><a @class(['dropdown-item', 'active' => $p === $period]) href="{{ here_with(['period' => $p]) }}">{{ __("period.$p") }}</a></li>
    @endforeach
  </ul>
</div>
@endif
<a class="btn btn-sm btn-grad" href="{{ route('reports.show', [$course->slug, 'progress', 'export' => 'csv']) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>{{ __('progress.export') }}</a>
@endsection
@section('content')
@if ($chart)
<p class="page-sub">{{ __('report.subtitle', ['course' => $course->title(), 'from' => fmt_date(new DateTimeImmutable($weeks[0])), 'to' => fmt_date(now())]) }}</p>
@push('scripts')
<script type="application/json" id="reportData">@json($chart)</script>
<script src="{{ shared_asset('vendor/chart.umd.min.js') }}"></script>
<script src="{{ shared_asset('js/reports.js') }}"></script>
@endpush
@endif
@yield('report')
@endsection

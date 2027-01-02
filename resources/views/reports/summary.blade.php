@extends('reports.layout')
@section('report')
<div class="row g-3 mb-3">
  @foreach ($kpis as $kpi)
  <div class="col-6 col-xl-3">
    <div class="panel kpi">
      <div class="kpi__label"><i class="bi {{ $kpi['icon'] }}" aria-hidden="true"></i>{{ $kpi['label'] }}</div>
      <div @class(['kpi__value', 'text-warning' => $kpi['warn']])>{{ $kpi['value'] }}</div>
      <div class="kpi__note">{{ $kpi['note'] }}</div>
    </div>
  </div>
  @endforeach
</div>
<x-chart name="activity" :title="__('report.chart_activity')" />
<div class="row g-3">
  <div class="col-lg-6">
    <section class="panel h-100">
      <div class="panel__head"><h2 class="panel__title">{{ __('report.stuck_title') }}</h2><a href="{{ route('reports.show', [$course->slug, 'lessons']) }}">{{ __('report.see_all') }}</a></div>
      <ul class="task-list">
        @forelse (collect($lessons)->where('stuck', '>', 0)->sortByDesc('stuck')->take(4) as $id => $n)
        <li><i class="bi bi-sign-stop" aria-hidden="true"></i><div><strong>{{ $course->lessons()[$id]->title() }}</strong><small>{{ __('report.stuck_n', ['n' => $n['stuck'], 'started' => $n['started']]) }}</small></div></li>
        @empty
        <li class="text-body-secondary">{{ __('report.stuck_none') }}</li>
        @endforelse
      </ul>
    </section>
  </div>
  <div class="col-lg-6">
    <section class="panel h-100">
      <div class="panel__head"><h2 class="panel__title">{{ __('risk.title') }} @if ($risk)<span class="counter">{{ count($risk) }}</span>@endif</h2><a href="{{ route('reports.show', [$course->slug, 'risk']) }}">{{ __('report.see_all') }}</a></div>
      <ul class="task-list">
        @forelse (array_slice($risk, 0, 4) as $r)
        <li><x-avatar :user="$r['student']" /><div><strong>{{ $r['student']->name }} <x-risk-tag :level="$r['level']" /></strong><small>{{ $r['reasons'][0] }}</small></div></li>
        @empty
        <li class="text-body-secondary">{{ __('risk.none') }}</li>
        @endforelse
      </ul>
    </section>
  </div>
</div>
@endsection

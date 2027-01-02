@extends('reports.layout')
@section('report')
<div class="admin-filter report-sort" role="group" aria-label="{{ __('report.sort') }}">
  <span class="text-body-secondary">{{ __('report.sort') }}:</span>
  @foreach (App\Http\Controllers\ReportController::ORDERS as $o)
  <a class="btn btn-sm {{ $o === $order ? 'btn-grad' : 'btn-ghost' }}" href="{{ here_with(['sort' => $o]) }}" @if ($o === $order) aria-current="true" @endif>{{ __("report.sort_$o") }}</a>
  @endforeach
</div>
<div class="row g-3">
  @foreach ($students as $s)
  <div class="col-md-6 col-xxl-4">
    <article class="panel student">
      <div class="student__top">
        <x-avatar :user="$s" class="avatar--lg" />
        <div class="student__who"><div class="student__name">{{ $s->name }}</div><div class="student__meta">{{ __('progress.last', ['date' => $s->last_at ? fmt_date(new DateTimeImmutable($s->last_at)) : __('report.never')]) }}</div></div>
        @if ($order === 'progress')<span class="student__rank">#{{ $loop->iteration }}</span>@endif
      </div>
      <div class="bar-row" aria-label="{{ __('progress.course') }}"><div class="bar"><span style="width: {{ $s->progress }}%"></span></div><span>{{ $s->progress }}%</span></div>
      <div class="student__stats">
        <span><i class="bi bi-play-btn" aria-hidden="true"></i>{{ __('progress.lessons', ['done' => $s->done, 'total' => count($course->lessonIds())]) }}</span>
        <span><i class="bi bi-clock" aria-hidden="true"></i>{{ __('report.minutes', ['n' => fmt_number((int) round($s->seconds / 60))]) }}</span>
        @if ($s->certificate)<span class="status status--ok"><i class="bi bi-award" aria-hidden="true"></i>{{ __('cert.tag') }}</span>@endif
      </div>
      <div class="spark" title="{{ __('report.spark') }}"><canvas data-spark="{{ $loop->index }}" aria-hidden="true"></canvas></div>
    </article>
  </div>
  @endforeach
</div>
@endsection

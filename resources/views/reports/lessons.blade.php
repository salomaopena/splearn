@extends('reports.layout')
@section('report')
@php($n = $students->count())
<p class="page-sub">{{ __('report.lessons_intro', ['n' => $n]) }}</p>
@foreach ($course->modules() as $module)
<section class="panel mb-3">
  <div class="panel__head"><h2 class="panel__title">{{ __('lesson.module_n', ['n' => $loop->iteration]) }} · {{ $module['title'] }}</h2></div>
  <ul class="lesson-stats">
    @foreach ($module['lessons'] as $id)
    @php($l = $lessons[$id])
    @php($percent = (int) round($l['done'] / $n * 100))
    <li>
      <span class="lesson-stats__num">{{ $loop->parent->iteration }}.{{ $loop->iteration }}</span>
      <span class="lesson-stats__title">{{ $course->lessons()[$id]->title() }}</span>
      <span class="lesson-stats__bar bar" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span>
      <span class="lesson-stats__nums">{{ __('report.lesson_line', ['done' => $l['done'], 'n' => $n, 'p' => $percent]) }}
        @if ($l['stuck'])<span class="tag tag--warn" title="{{ __('report.stuck_n', ['n' => $l['stuck'], 'started' => $l['started']]) }}"><i class="bi bi-sign-stop" aria-hidden="true"></i> {{ $l['stuck'] }}</span>@endif</span>
    </li>
    @endforeach
  </ul>
</section>
@endforeach
@endsection

{{-- Who follows the course sees where they are and what comes next; anybody else sees what it is about and how to enrol. --}}
@extends('layouts.app', ['title' => __('tab.overview')])
@section('actions')
@can('reports.view')
<a class="btn btn-sm btn-ghost" href="{{ route('reports.show', $course->slug) }}"><i class="bi bi-graph-up me-1" aria-hidden="true"></i>{{ __('tab.reports') }}</a>
@endcan
@if ($status === 'active' && ! $staff)
<form method="post" action="{{ route('enrollment.destroy', $course->slug) }}" data-confirm="{{ __('enroll.confirm_leave') }}">
  @csrf @method('delete')
  <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>{{ __('enroll.leave') }}</button>
</form>
@endif
@endsection
@php($total = count($course->lessonIds()))
@section('content')
@if ($access)
<div class="row g-3">
  <div class="col-lg-8 col-xxl-9">
@endif
    <section @class(['panel', 'course-hero', 'mb-3', 'course-entry' => ! $access, 'course-hero--cover' => $course->coverUrl()])>
      @if ($course->coverUrl())<img class="course-hero__cover" src="{{ $course->coverUrl() }}" alt="">@endif
      <div class="course-hero__body">
        <div class="course-hero__kicker">&lt;{{ $course->slug }} /&gt;</div>
        <h2>{{ $course->title() }}</h2>
        @if ($course->lead())<p>{{ $course->lead() }}</p>@endif
        @if ($access)
        <a href="{{ route('lessons.show', [$course->slug, $course->nextLesson($done)]) }}" class="btn btn-grad"><i class="bi bi-play-fill me-1" aria-hidden="true"></i>{{ __('course.continue') }}</a>
        @else
        <p class="catalog__meta">
          @if ($course->instructor())<span><i class="bi bi-person-video3" aria-hidden="true"></i> {{ $course->instructor() }}</span>@endif
          @if ($course->levelKey())<span><i class="bi bi-bar-chart" aria-hidden="true"></i> {{ __($course->levelKey()) }}</span>@endif
          <span><i class="bi bi-layers" aria-hidden="true"></i> {{ __('catalog.modules_n', ['n' => count($course->modules())]) }}</span>
          <span><i class="bi bi-play-btn" aria-hidden="true"></i> {{ __('course.lessons_n', ['n' => $total]) }}</span>
          @if ($course->hours())<span><i class="bi bi-clock" aria-hidden="true"></i> {{ __('course.hours', ['n' => fmt_number($course->hours())]) }}</span>@endif
          @if ($course->starts())<span><i class="bi bi-calendar-event" aria-hidden="true"></i> {{ fmt_date($course->starts()) }}</span>@endif
        </p>
        <p class="enroll-note">{{ __('enroll.note_'.($status === 'pending' ? 'pending' : $course->enrollmentMode())) }}</p>
        <div class="enroll-actions"><x-enroll-action :course="$course" :status="$status" /></div>
        @endif
      </div>
    </section>

    @if ($pending)
    <section class="panel mb-3" aria-labelledby="next-h">
      <div class="panel__head"><h2 class="panel__title" id="next-h">{{ __('course.upcoming') }}</h2><a href="{{ route('quizzes.index', $course->slug) }}">{{ __('quiz.all') }}</a></div>
      <ul class="next-list">
        @foreach ($pending as $quiz)
        <li>
          <span class="next-list__icon" aria-hidden="true"><i class="bi bi-patch-question"></i></span>
          <div class="next-list__body"><a href="{{ route('quizzes.show', [$course->slug, $quiz->id]) }}">{{ $quiz->title() }}</a><small>{{ __('lesson.module_n', ['n' => $quiz->module]) }} · {{ __('quiz.questions_n', ['n' => count($quiz->questions)]) }}</small></div>
          @if ($r = $results[$quiz->id] ?? null)<span class="tag tag--warn">{{ __('quiz.status_failed', ['score' => fmt_number($r['best'])]) }}</span>@else<span class="tag">{{ __('quiz.status_new') }}</span>@endif
        </li>
        @endforeach
      </ul>
    </section>
    @endif

    <section class="panel">
      <div class="panel__head">
        <h2 class="panel__title">{{ __($access ? 'course.modules' : 'enroll.programme') }}</h2>
        @if ($access)<span class="text-body-secondary">{{ __('course.lessons_n', ['n' => $total]) }}@if ($course->hours()) · {{ __('course.hours', ['n' => fmt_number($course->hours())]) }}@endif</span>@endif
      </div>
      <ol class="module-list">
        @foreach ($course->modules() as $module)
        @php($percent = $access ? App\Courses\Enrolments::percent($module['lessons'], $done) : 0)
        <li @class(['is-done' => $percent === 100])>
          <span class="module-num">@if ($percent === 100)<i class="bi bi-check-lg" aria-hidden="true"></i>@else{{ $loop->iteration }}@endif</span>
          @if ($access)
          <a class="module-title" href="{{ route('lessons.show', [$course->slug, $module['lessons'][0]]) }}">{{ $module['title'] }}</a>
          @else
          <span class="module-title">{{ $module['title'] }}</span>
          @endif
          <div class="module-meta">
            <span>{{ __('course.lessons_n', ['n' => count($module['lessons'])]) }}</span>
            @if ($module['hours'])<span>{{ __('course.hours', ['n' => fmt_number($module['hours'])]) }}</span>@endif
            @if ($access)<span class="bar" aria-hidden="true"><span style="width: {{ $percent }}%"></span></span><span>{{ $percent }}%</span>@endif
          </div>
        </li>
        @endforeach
      </ol>
    </section>
@if ($access)
  </div>
  <aside class="col-lg-4 col-xxl-3">
    <section class="panel panel__body mb-3">
      <h2 class="panel__title mb-3">{{ __('course.your_progress') }}</h2>
      <div class="d-flex align-items-center gap-3">
        <div class="ring" style="--p: {{ $progress }}" data-label="{{ $progress }}%" role="img" aria-label="{{ $progress }}%"></div>
        <div class="text-body-secondary">{{ __('progress.lessons', ['done' => count($done), 'total' => $total]) }}</div>
      </div>
    </section>
    @if ($certificateBox)
    <section @class(['panel', 'panel__body', 'mb-3', 'cert-box', 'cert-box--ready' => ! $certificate && ! $blocker])>
      <div class="cert-box__head"><i class="bi {{ $certificate?->revoked_at ? 'bi-x-octagon' : 'bi-award' }}" aria-hidden="true"></i><h2 class="panel__title">{{ __('cert.box_title') }}</h2></div>
      @if ($certificate?->revoked_at)
      <p>{{ __('cert.box_revoked') }}</p>
      @elseif ($certificate)
      <p>{{ __('cert.box_have', ['date' => fmt_date($certificate->issued_at)]) }}</p>
      <a class="btn btn-sm btn-ghost" href="{{ route('certificate.show', ['code' => $certificate->formattedCode()]) }}"><i class="bi bi-eye me-1" aria-hidden="true"></i>{{ __('cert.open') }}</a>
      @elseif (! $blocker)
      <p>{{ __('cert.box_ready') }}</p>
      <form method="post" action="{{ route('certificates.store', $course->slug) }}">@csrf <button class="btn btn-grad"><i class="bi bi-award me-1" aria-hidden="true"></i>{{ __('cert.get') }}</button></form>
      @elseif ($blocker === 'cert.err_grade')
      <p>{{ __('cert.box_grade', ['min' => fmt_number($course->certificateGrade()), 'grade' => fmt_number($grade)]) }}</p>
      <a class="btn btn-sm btn-ghost" href="{{ route('quizzes.index', $course->slug) }}"><i class="bi bi-patch-question me-1" aria-hidden="true"></i>{{ __('tab.quizzes') }}</a>
      @else
      <p>{{ __('cert.box_todo', ['left' => $total - count($done)]) }}</p>
      @endif
    </section>
    @endif
    <section class="panel panel__body">
      <h2 class="panel__title mb-2">{{ __('course.about') }}</h2>
      <ul class="facts mb-3">
        @if ($course->instructor())<li><span>{{ __('course.teacher') }}</span><strong>{{ $course->instructor() }}</strong></li>@endif
        @if ($course->hours())<li><span>{{ __('course.workload') }}</span><strong>{{ __('course.hours', ['n' => fmt_number($course->hours())]) }}</strong></li>@endif
        @if ($course->starts() && $course->ends())<li><span>{{ __('course.dates') }}</span><strong>{{ fmt_date($course->starts()) }} – {{ fmt_date($course->ends()) }}</strong></li>@endif
      </ul>
      @foreach ($course->tags() as $tag)<span class="tag">{{ $tag }}</span> @endforeach
    </section>
  </aside>
</div>
@endif
@endsection

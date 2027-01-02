{{-- Who follows the course sees where they are and what comes next; anybody else sees what it is about and how to enrol. --}}
@extends('layouts.app', ['title' => __('tab.overview')])
@if ($status === 'active' && ! $staff)
@section('actions')
<form method="post" action="{{ route('enrollment.destroy', $course->slug) }}" data-confirm="{{ __('enroll.confirm_leave') }}">
  @csrf @method('delete')
  <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>{{ __('enroll.leave') }}</button>
</form>
@endsection
@endif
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

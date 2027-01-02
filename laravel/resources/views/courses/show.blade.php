@extends('layouts.app', ['title' => __('tab.overview')])
@if ($status === 'active' && ! $staff)
@section('actions')
<form method="post" action="{{ route('enrollment.destroy', $course->slug) }}" data-confirm="{{ __('enroll.confirm_leave') }}">
  @csrf @method('delete')
  <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>{{ __('enroll.leave') }}</button>
</form>
@endsection
@endif
@section('content')
<section @class(['panel', 'course-hero', 'mb-3', 'course-entry', 'course-hero--cover' => $course->coverUrl()])>
  @if ($course->coverUrl())<img class="course-hero__cover" src="{{ $course->coverUrl() }}" alt="">@endif
  <div class="course-hero__body">
    <div class="course-hero__kicker">&lt;{{ $course->slug }} /&gt;</div>
    <h2>{{ $course->title() }}</h2>
    @if ($course->lead())<p>{{ $course->lead() }}</p>@endif
    <p class="catalog__meta">
      @if ($course->instructor())<span><i class="bi bi-person-video3" aria-hidden="true"></i> {{ $course->instructor() }}</span>@endif
      @if ($course->levelKey())<span><i class="bi bi-bar-chart" aria-hidden="true"></i> {{ __($course->levelKey()) }}</span>@endif
      <span><i class="bi bi-layers" aria-hidden="true"></i> {{ __('catalog.modules_n', ['n' => count($course->modules())]) }}</span>
      <span><i class="bi bi-play-btn" aria-hidden="true"></i> {{ __('course.lessons_n', ['n' => count($course->lessonIds())]) }}</span>
      @if ($course->hours())<span><i class="bi bi-clock" aria-hidden="true"></i> {{ __('course.hours', ['n' => fmt_number($course->hours())]) }}</span>@endif
      @if ($course->starts())<span><i class="bi bi-calendar-event" aria-hidden="true"></i> {{ fmt_date($course->starts()) }}</span>@endif
    </p>
    @if ($access)
    <div class="catalog__progress"><span class="bar" aria-hidden="true"><span style="width: {{ $progress }}%"></span></span><small>{{ __('catalog.progress', ['n' => $progress]) }}</small></div>
    @else
    <p class="enroll-note">{{ __('enroll.note_'.($status === 'pending' ? 'pending' : $course->enrollmentMode())) }}</p>
    <div class="enroll-actions"><x-enroll-action :course="$course" :status="$status" /></div>
    @endif
  </div>
</section>

<section class="panel">
  <div class="panel__head"><h2 class="panel__title">{{ __('enroll.programme') }}</h2></div>
  <ol class="module-list">
    @foreach ($course->modules() as $module)
    <li>
      <span class="module-num">{{ $loop->iteration }}</span>
      <span class="module-title">{{ $module['title'] }}</span>
      <div class="module-meta">
        <span>{{ __('course.lessons_n', ['n' => count($module['lessons'])]) }}</span>
        @if ($module['hours'])<span>{{ __('course.hours', ['n' => fmt_number($module['hours'])]) }}</span>@endif
        @if ($access)<span>{{ App\Courses\Enrolments::percent($module['lessons'], $done) }}%</span>@endif
      </div>
    </li>
    @endforeach
  </ol>
</section>
@endsection

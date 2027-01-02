@extends('layouts.app', ['title' => __('tab.quizzes')])
@section('actions')@include('quizzes.actions')@endsection
@section('content')
@if (! $course->quizzes())
<x-empty icon="bi-patch-question" :title="__('quiz.none_title')" :text="__(auth()->user()->can('course.edit') ? 'quiz.none_staff' : 'quiz.none_text')" />
@else
<p class="text-body-secondary quiz-intro">
  {{ __('quiz.intro') }}
  @if ($grade !== null)<strong class="quiz-intro__grade">{{ __('quiz.your_grade', ['grade' => fmt_number($grade)]) }}</strong>@endif
  @if ($course->certificateGrade())<span>{{ __('quiz.cert_min', ['min' => fmt_number($course->certificateGrade())]) }}</span>@endif
</p>
<ul class="quiz-list">
  @foreach ($course->quizzes() as $quiz)
  @php($result = $results[$quiz->id] ?? null)
  @php($passed = ! empty($result['passed']))
  @php($href = route('quizzes.show', [$course->slug, $quiz->id]))
  <li @class(['panel', 'quiz-card', 'is-passed' => $passed])>
    <span class="quiz-card__icon" aria-hidden="true"><i class="bi {{ $passed ? 'bi-patch-check' : 'bi-patch-question' }}"></i></span>
    <div class="quiz-card__body">
      <p class="quiz-card__module">{{ __('lesson.module_n', ['n' => $quiz->module]) }} · {{ $quiz->moduleTitle() }}</p>
      <h2 class="quiz-card__title"><a href="{{ $href }}">{{ $quiz->title() }}</a></h2>
      <x-quiz-meta :quiz="$quiz" :result="$result" />
    </div>
    <a class="btn btn-sm {{ $result ? 'btn-ghost' : 'btn-grad' }}" href="{{ $href }}">{{ __($quiz->attemptsLeft($result) === 0 ? 'quiz.see_result' : ($result ? 'quiz.retry' : 'quiz.start')) }}<span class="visually-hidden">: {{ $quiz->title() }}</span></a>
  </li>
  @endforeach
</ul>
@endif
@endsection

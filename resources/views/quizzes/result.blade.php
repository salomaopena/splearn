@extends('layouts.app', ['title' => $quiz->title()])
@php($passed = (bool) $attempt->passed)
@php($score = fmt_number((float) $attempt->score))
@php($left = $quiz->attemptsLeft($result))
@php($reveal = $quiz->reveals($result))
@php($total = count($quiz->questions))
@section('actions')@include('quizzes.actions')@endsection
@section('content')
<section @class(['panel', 'panel__body', 'quiz-result', 'is-passed' => $passed]) aria-labelledby="quiz-h">
  <div class="ring" style="--p: {{ (int) round($attempt->score) }}" data-label="{{ $score }}%" role="img" aria-label="{{ $score }}%"></div>
  <div class="quiz-result__text">
    <p class="quiz-card__module">{{ fmt_date(new DateTimeImmutable($attempt->created_at)) }}</p>
    <h2 id="quiz-h">{{ __($passed ? 'quiz.result_passed' : 'quiz.result_failed') }}</h2>
    <p>{{ __('quiz.result_count', ['right' => count(array_filter($attempt->correct)), 'total' => $total, 'pass' => fmt_number($quiz->pass)]) }}
      @if ($result['best'] > $attempt->score){{ __('quiz.best_is', ['score' => fmt_number($result['best'])]) }}@endif</p>
    <div class="quiz-result__actions">
      @if ($left !== 0)
      <a class="btn btn-grad" href="{{ route('quizzes.show', [$course->slug, $quiz->id]) }}"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>{{ __('quiz.retry') }}</a>
      @endif
      <a class="btn btn-ghost" href="{{ route('quizzes.index', $course->slug) }}">{{ __('quiz.all') }}</a>
    </div>
    @if ($left !== null)<small>{{ __('quiz.attempts_left', ['n' => $left, 'max' => $quiz->maxAttempts]) }}</small>@endif
  </div>
</section>
@unless ($reveal)
<p class="text-body-secondary quiz-hidden-note"><i class="bi bi-eye-slash me-1" aria-hidden="true"></i>{{ __('quiz.answers_hidden') }}</p>
@endunless
<ol class="quiz-review">
  @foreach ($quiz->questions as $q)
  @php($right = ! empty($attempt->correct[$q['id']]))
  <li class="panel quiz-review__item {{ $right ? 'is-right' : 'is-wrong' }}">
    <p class="quiz-q__num"><i class="bi {{ $right ? 'bi-check-circle-fill' : 'bi-x-circle-fill' }}" aria-hidden="true"></i> {{ __('quiz.question_n', ['n' => $loop->iteration, 'total' => $total]) }} · {{ __($right ? 'quiz.right' : 'quiz.wrong') }}</p>
    <p class="quiz-q__text">{!! nl2br(e(tr($q['text']))) !!}</p>
    <dl class="quiz-review__answers">
      <dt>{{ __('quiz.your_answer') }}</dt><dd>{{ App\Courses\Quiz::answerText($q, $attempt->answers[$q['id']] ?? null) }}</dd>
      @if ($reveal && ! $right)
      <dt>{{ __('quiz.right_answer') }}</dt><dd>{{ App\Courses\Quiz::answerText($q, $q['answer']) }}</dd>
      @endif
    </dl>
    @if ($reveal && isset($q['explain']))<p class="quiz-review__explain"><i class="bi bi-lightbulb me-1" aria-hidden="true"></i>{!! nl2br(e(tr($q['explain']))) !!}</p>@endif
  </li>
  @endforeach
</ol>
@endsection

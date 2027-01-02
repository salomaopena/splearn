{{-- Questions, score to pass, attempts left and where the user is. --}}
@props(['quiz', 'result'])
@php($left = $quiz->attemptsLeft($result))
<p class="quiz-card__meta">
  <span>{{ __('quiz.questions_n', ['n' => count($quiz->questions)]) }}</span>
  <span>{{ __('quiz.pass_at', ['n' => fmt_number($quiz->pass)]) }}</span>
  <span>{{ $left === null ? __('quiz.attempts_unlimited') : __('quiz.attempts_left', ['n' => $left, 'max' => $quiz->maxAttempts]) }}</span>
  @if (! $result)
  <span class="tag">{{ __('quiz.status_new') }}</span>
  @elseif ($result['passed'])
  <span class="tag tag--ok"><i class="bi bi-check2" aria-hidden="true"></i> {{ __('quiz.status_passed', ['score' => fmt_number($result['best'])]) }}</span>
  @else
  <span class="tag tag--warn">{{ __('quiz.status_failed', ['score' => fmt_number($result['best'])]) }}</span>
  @endif
</p>

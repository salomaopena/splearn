{{-- The form of a quiz. Only the questions and options are printed here: never the answers or the explanations. --}}
@extends('layouts.app', ['title' => $quiz->title()])
@section('actions')@include('quizzes.actions')@endsection
@section('content')
<section class="panel panel__body quiz-head">
  <p class="quiz-card__module">{{ __('lesson.module_n', ['n' => $quiz->module]) }} · {{ $quiz->moduleTitle() }}</p>
  <x-quiz-meta :quiz="$quiz" :result="$result" />
</section>
<form method="post" class="quiz-form" data-confirm="{{ __('quiz.confirm_submit') }}">
  @csrf
  <ol class="quiz-questions">
    @foreach ($quiz->questions as $q)
    @php($id = 'q-'.$q['id'])
    @php($many = $q['type'] === 'multiple')
    <li class="panel quiz-q">
      <fieldset aria-describedby="{{ $id }}-text">
        <legend class="quiz-q__num">{{ __('quiz.question_n', ['n' => $loop->iteration, 'total' => count($quiz->questions)]) }}
          @if ($many)<span class="quiz-q__hint">{{ __('quiz.pick_all') }}</span>@endif</legend>
        <p class="quiz-q__text" id="{{ $id }}-text">{!! nl2br(e(tr($q['text']))) !!}</p>
        @if ($q['type'] === 'short')
        <label class="visually-hidden" for="{{ $id }}-in">{{ __('quiz.your_answer') }}</label>
        <input class="form-control quiz-short" id="{{ $id }}-in" name="a[{{ $q['id'] }}]" maxlength="200" autocomplete="off" placeholder="{{ __('quiz.type_answer') }}">
        @else
        <div @class(['quiz-options', 'quiz-options--row' => $q['type'] === 'truefalse'])>
          @foreach ($q['type'] === 'truefalse' ? [1 => __('quiz.true'), 0 => __('quiz.false')] : array_map(tr(...), $q['options']) as $value => $text)
          <label class="quiz-option" for="{{ $id }}-{{ $value }}">
            <input class="form-check-input" type="{{ $many ? 'checkbox' : 'radio' }}" id="{{ $id }}-{{ $value }}" name="a[{{ $q['id'] }}]{{ $many ? '[]' : '' }}" value="{{ $value }}">
            <span>{{ $text }}</span>
          </label>
          @endforeach
        </div>
        @endif
      </fieldset>
    </li>
    @endforeach
  </ol>
  <div class="quiz-submit">
    <button class="btn btn-grad" type="submit"><i class="bi bi-send-check me-1" aria-hidden="true"></i>{{ __('quiz.submit') }}</button>
  </div>
</form>
@endsection

@extends('layouts.app', ['title' => __('tab.grades')])
@section('actions')
<a class="btn btn-sm btn-ghost" href="{{ route('quizzes.index', $course->slug) }}"><i class="bi bi-patch-question me-1" aria-hidden="true"></i>{{ __('tab.quizzes') }}</a>
@if ($quizzes && $rows->isNotEmpty())
<a class="btn btn-sm btn-grad" href="{{ route('grades.index', [$course->slug, 'export' => 'csv']) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>{{ __('progress.export') }}</a>
@endif
@endsection
@section('content')
@if (! $quizzes)
<x-empty icon="bi-journal-check" :title="__('quiz.none_title')" :text="__('quiz.none_staff')" />
@elseif ($rows->isEmpty())
<x-empty icon="bi-people" :title="__('report.no_students_title')" :text="__('report.no_students_text')" />
@else
<p class="text-body-secondary grades-intro">{{ __('grades.intro') }} @if ($minimum)<strong>{{ __('quiz.cert_min', ['min' => fmt_number($minimum)]) }}</strong>@endif</p>
<div class="panel table-scroll" tabindex="0" role="region" aria-label="{{ __('tab.grades') }}">
  <table class="grade-table">
    <thead>
      <tr>
        <th scope="col">{{ __('report.csv_name') }}</th>
        @foreach ($quizzes as $quiz)
        <th scope="col" class="num"><span class="grade-table__module">{{ __('lesson.module_n', ['n' => $quiz->module]) }}</span>{{ $quiz->title() }}</th>
        @endforeach
        <th scope="col" class="num">{{ __('grades.col_grade') }}</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($rows as $row)
      <tr>
        <th scope="row"><span class="grade-table__who"><x-avatar :user="$row['student']" /><span>{{ $row['student']->name }}<small>{{ $row['student']->email }}</small></span></span></th>
        @foreach ($quizzes as $quiz)
        <td class="num">
          @if ($r = $row['results'][$quiz->id] ?? null)
          <span class="grade grade--{{ $r['passed'] ? 'ok' : 'warn' }}">{{ fmt_number($r['best']) }}%</span> <small>{{ __('grades.attempts', ['n' => $r['count']]) }}</small>
          @else
          <span class="grade grade--none" title="{{ __('quiz.status_new') }}">—</span>
          @endif
        </td>
        @endforeach
        <td class="num">
          <strong @class(['grade', 'grade--ok' => $minimum && $row['grade'] >= $minimum, 'grade--warn' => $minimum && $row['grade'] < $minimum])>{{ fmt_number($row['grade']) }}%</strong>
          @if ($row['student']->certificate)<small><i class="bi bi-award" aria-hidden="true"></i> {{ __('grades.has_cert') }}</small>@endif
        </td>
      </tr>
      @endforeach
    </tbody>
    <tfoot>
      <tr>
        <th scope="row">{{ __('grades.summary') }}</th>
        @foreach ($stats as $s)
        <td class="num"><span>{{ $s['average'] === null ? '—' : fmt_number($s['average']).'%' }}</span> <small>{{ __('grades.passed_of', $s) }}</small></td>
        @endforeach
        <td class="num"><span>{{ fmt_number(round($rows->avg('grade'), 1)) }}%</span></td>
      </tr>
    </tfoot>
  </table>
</div>
@endif
@endsection

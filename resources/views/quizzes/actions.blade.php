@isset($quiz)
<a class="btn btn-sm btn-ghost" href="{{ route('quizzes.index', $course->slug) }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>{{ __('quiz.all') }}</a>
@endisset
@can('grades.manage')
<a class="btn btn-sm btn-ghost" href="{{ route('grades.index', $course->slug) }}"><i class="bi bi-journal-check me-1" aria-hidden="true"></i>{{ __('tab.grades') }}</a>
@endcan

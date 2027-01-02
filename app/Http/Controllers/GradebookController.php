<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\Grades;
use App\Courses\Quiz;
use App\Courses\Reports;
use App\Models\User;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Best score of each enrolled student in each quiz, and the course grade. ?export=csv downloads it. */
class GradebookController extends Controller
{
    public function __invoke(Request $request, Course $course, Reports $reports, Grades $grades): View|Response
    {
        $request->session()->put('course', $course->slug);
        $quizzes = $course->quizzes();
        $book = $grades->gradebook($course);
        $rows = $reports->students($course)->map(fn (User $s) => [
            'student' => $s,
            'results' => $book[$s->id] ?? [],
            'grade' => Grades::average($course, $book[$s->id] ?? []) ?? 0.0,
        ]);

        if ($request->query('export') === 'csv' && $quizzes) {
            return Csv::download("grades-$course->slug",
                [__('report.csv_name'), __('report.csv_email'), ...array_map(fn (Quiz $q) => $q->title(), $quizzes), __('grades.col_grade')],
                $rows->map(fn (array $r) => [
                    $r['student']->name, $r['student']->email,
                    ...array_map(fn (Quiz $q) => isset($r['results'][$q->id]) ? fmt_number($r['results'][$q->id]['best']) : '', $quizzes),
                    fmt_number($r['grade']),
                ]));
        }

        $stats = [];
        foreach ($quizzes as $quiz) {                     // average of who took it
            $taken = $rows->pluck('results')->pluck($quiz->id)->filter();
            $stats[$quiz->id] = ['taken' => $taken->count(), 'passed' => $taken->where('passed', true)->count(), 'average' => $taken->isEmpty() ? null : round($taken->avg('best'), 1)];
        }

        return view('grades', ['course' => $course, 'quizzes' => $quizzes, 'rows' => $rows, 'stats' => $stats, 'minimum' => $course->certificateGrade()]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\Grades;
use App\Courses\Quiz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The quizzes of a course: list, answer, result. Right answers show only when Quiz::reveals() allows it. */
class QuizController extends Controller
{
    public function __construct(private readonly Grades $grades) {}

    public function index(Request $request, Course $course): View
    {
        $results = $this->grades->results($request->user(), $course);

        return view('quizzes.index', ['course' => $course, 'results' => $results, 'grade' => $results ? Grades::average($course, $results) : null]);
    }

    public function show(Request $request, Course $course, string $quiz): View|RedirectResponse
    {
        $quiz = $this->find($course, $quiz);
        $result = $this->grades->results($request->user(), $course)[$quiz->id] ?? null;
        if ($quiz->attemptsLeft($result) === 0) {
            return to_route('quizzes.result', [$course->slug, $quiz->id, $result['last']]);
        }

        return view('quizzes.show', ['course' => $course, 'quiz' => $quiz, 'result' => $result]);
    }

    public function submit(Request $request, Course $course, string $quiz): RedirectResponse
    {
        $quiz = $this->find($course, $quiz);
        $answers = $request->input('a');
        $attempt = $this->grades->submit($request->user(), $course, $quiz, is_array($answers) ? $answers : []);

        return $attempt
            ? to_route('quizzes.result', [$course->slug, $quiz->id, $attempt])
            : to_route('quizzes.result', [$course->slug, $quiz->id, $this->grades->results($request->user(), $course)[$quiz->id]['last']])->with('flash', ['type' => 'warning', 'message' => __('quiz.err_no_attempts')]);
    }

    public function result(Request $request, Course $course, string $quiz, int $attempt): View
    {
        $quiz = $this->find($course, $quiz);
        $row = $this->grades->attempt($request->user(), $course, $quiz, $attempt) ?? abort(404);

        return view('quizzes.result', [
            'course' => $course,
            'quiz' => $quiz,
            'attempt' => $row,
            'result' => $this->grades->results($request->user(), $course)[$quiz->id],
        ]);
    }

    private function find(Course $course, string $id): Quiz
    {
        return $course->quiz($id) ?? abort(404);
    }
}

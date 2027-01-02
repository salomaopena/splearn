<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\Enrolments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The signed-in user joins a course, asks to join it, cancels the request or leaves. */
class EnrollmentController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        $flash = match ($this->enrolments->join($request->user(), $course)) {
            'active' => ['type' => 'success', 'message' => __('enroll.done', ['course' => $course->title()])],
            'pending' => ['type' => 'info', 'message' => __('enroll.requested')],
            default => ['type' => 'danger', 'message' => __('enroll.err_closed')],
        };

        return to_route('courses.show', $course->slug)->with('flash', $flash);
    }

    public function destroy(Request $request, Course $course): RedirectResponse
    {
        $was = $this->enrolments->leave($request->user(), $course);
        $response = to_route('courses.index');

        return $was ? $response->with('flash', ['type' => 'info', 'message' => __($was === 'pending' ? 'enroll.request_cancelled' : 'enroll.left')]) : $response;
    }
}

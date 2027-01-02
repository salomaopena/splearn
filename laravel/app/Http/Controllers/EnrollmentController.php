<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\Enrolments;
use App\Models\User;
use App\Support\Notifications;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The signed-in user joins a course, asks to join it, cancels the request or leaves. */
class EnrollmentController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments) {}

    public function store(Request $request, Course $course): RedirectResponse
    {
        $before = $this->enrolments->status($request->user(), $course);
        $now = $this->enrolments->join($request->user(), $course);
        if ($now === 'pending' && ! $before) {
            foreach (User::whereIn('role', ['teacher', 'admin'])->where('status', 'active')->get() as $staff) {
                Notifications::send($staff, 'enroll_request', ['student' => $request->user()->name, 'course' => $course->slug]);
            }
        }
        $flash = match ($now) {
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

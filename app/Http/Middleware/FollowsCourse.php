<?php

namespace App\Http\Middleware;

use App\Courses\Enrolments;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pages inside a course: only for who is enrolled, and for teachers. The course becomes the one of the menus. */
class FollowsCourse
{
    public function __construct(private readonly Enrolments $enrolments) {}

    public function handle(Request $request, Closure $next): Response
    {
        $course = $request->route('course');
        $request->session()->put('course', $course->slug);

        return $this->enrolments->hasAccess($request->user(), $course)
            ? $next($request)
            : to_route('courses.show', $course->slug);           // it has the button to enrol
    }
}

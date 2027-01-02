<?php

namespace App\Http\Controllers;

use App\Courses\Certificates;
use App\Courses\Course;
use App\Courses\CourseRepository;
use App\Courses\Enrolments;
use App\Courses\Grades;
use App\Models\Certificate;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CourseController extends Controller
{
    public function __construct(private readonly Enrolments $enrolments) {}

    /** Catalogue: every published course (drafts too for who edits courses). */
    public function index(Request $request, CourseRepository $courses): View
    {
        $user = $request->user();

        return view('courses.index', ['courses' => array_map(fn (Course $c) => [
            'course' => $c,
            'status' => $this->enrolments->status($user, $c),
            'access' => $this->enrolments->hasAccess($user, $c),
            'progress' => Enrolments::percent($c->lessonIds(), $this->enrolments->lessonsDone($user, $c)),
        ], $courses->visibleTo($user))]);
    }

    /** What the course is about, its programme, and the button to enrol or the progress so far. */
    public function show(Request $request, Course $course, Grades $grades, Certificates $certificates): View
    {
        $request->session()->put('course', $course->slug);
        $user = $request->user();
        $done = $this->enrolments->lessonsDone($user, $course);

        $status = $this->enrolments->status($user, $course);
        $certificate = $course->hasCertificate() ? Certificate::ownedBy($user, $course) : null;

        return view('courses.show', [
            'course' => $course,
            'status' => $status,
            'access' => $this->enrolments->hasAccess($user, $course),
            'staff' => $this->enrolments->isStaff($user),
            'done' => $done,
            'progress' => Enrolments::percent($course->lessonIds(), $done),
            'results' => $results = $grades->results($user, $course),
            'pending' => $status === 'active' ? array_slice($grades->pending($user, $course), 0, 4) : [],
            'certificate' => $certificate,
            'certificateBox' => $certificate || ($course->hasCertificate() && $status === 'active'),
            'blocker' => $certificate ? null : $certificates->blocker($user, $course),
            'grade' => Grades::average($course, $results),
        ]);
    }
}

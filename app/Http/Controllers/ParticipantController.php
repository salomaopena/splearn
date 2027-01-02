<?php

namespace App\Http\Controllers;

use App\Courses\Certificates;
use App\Courses\Course;
use App\Courses\Enrolments;
use App\Courses\Reports;
use App\Models\Certificate;
use App\Models\User;
use App\Support\Invitations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/** Who is enrolled in a course, and the requests waiting for approval. Changes need the permission "enrollments.manage". */
class ParticipantController extends Controller
{
    private const MAX_EMAILS = 500;

    private const MAX_LINES = 1000;

    public function __construct(private readonly Enrolments $enrolments) {}

    public function index(Request $request, Course $course, Reports $reports): View
    {
        $request->session()->put('course', $course->slug);
        $search = trim(self::text($request, 'q'));
        $students = $reports->students($course);
        $wanted = normalize_text($search);

        return view('participants', [
            'course' => $course,
            'total' => $students->count(),
            'students' => $wanted === '' ? $students : $students->filter(fn (User $s) => str_contains(normalize_text($s->name).' '.$s->email, $wanted)),
            'pending' => $this->enrolments->pending($course),
            'certificates' => Certificate::where('course_slug', $course->slug)->get()->keyBy('user_id'),
            'search' => $search,
            'manage' => $request->user()->can('enrollments.manage'),
            'creates' => self::mayCreate($request),
        ]);
    }

    /** One or more e-mails, e.g. pasted from a spreadsheet. */
    public function store(Request $request, Course $course): RedirectResponse
    {
        $emails = array_unique(preg_split('/[\s,;]+/', mb_strtolower(self::text($request, 'emails')), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $emails = array_slice($emails, 0, self::MAX_EMAILS);
        $users = User::whereIn('email', $emails)->where('status', 'active')->get()->keyBy(fn (User $u) => mb_strtolower($u->email));
        $added = $users->filter(fn (User $u) => $this->enrolments->activate($u, $course, $request->user()))->count();

        return $this->done($course, $added ? 'success' : 'info', __('participants.added', ['n' => $added, 'already' => $users->count() - $added]),
            self::some('participants.unknown', array_diff($emails, $users->keys()->all())));
    }

    /** A CSV file or pasted lines, one student each: name and e-mail in any order, separated by ; , or tab. */
    public function import(Request $request, Course $course): RedirectResponse
    {
        $request->validate(['csv' => ['nullable', 'file', 'max:1000']], ['csv' => __('participants.import_bad_file')]);
        $text = self::text($request, 'rows')."\n".self::utf8((string) $request->file('csv')?->get());
        $create = self::mayCreate($request);
        $counts = ['added' => 0, 'created' => 0, 'already' => 0];
        $skipped = [];

        foreach (array_slice(preg_split('/\R/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, self::MAX_LINES) as $line) {
            [$name, $email] = self::nameAndEmail($line);
            if ($email === null) {
                if ($name !== '' && ! preg_match('/^(nome|name|e-?mail|aluno|student)$/i', $name)) {
                    $skipped[] = Str::limit(trim($line), 40, '…');
                }

                continue;
            }
            $user = User::where('email', $email)->first();
            if ($new = ! $user && $create && mb_strlen($name) >= 2) {
                $user = Invitations::create(mb_substr($name, 0, 120), $email, $request->user());
                $counts['created']++;
            }
            if (! $user?->isActive()) {
                $skipped[] = $email.(! $user && $create ? ' ('.__('participants.import_no_name').')' : '');

                continue;
            }
            $counts[$this->enrolments->activate($user, $course, $request->user(), mail: ! $new) ? 'added' : 'already']++;
        }

        return $this->done($course, $counts['added'] ? 'success' : 'info', __('participants.imported', $counts),
            self::some($create ? 'participants.import_skipped' : 'participants.unknown', $skipped));
    }

    public function approve(Request $request, Course $course, int $student): RedirectResponse
    {
        $this->enrolments->activate($this->enrolments->pending($course)->firstWhere('id', $student) ?? abort(404), $course, $request->user());

        return $this->done($course, 'success', __('participants.approved'));
    }

    public function approveAll(Request $request, Course $course): RedirectResponse
    {
        $n = $this->enrolments->pending($course)->filter(fn (User $u) => $this->enrolments->activate($u, $course, $request->user()))->count();

        return $this->done($course, 'success', __('participants.approved_n', ['n' => $n]));
    }

    /** Refuses a request or takes a student out of the course. */
    public function destroy(Course $course, User $student): RedirectResponse
    {
        $was = $this->enrolments->remove($student, $course) ?? abort(404);

        return $this->done($course, 'info', __($was === 'pending' ? 'participants.rejected' : 'participants.removed'));
    }

    public function revoke(Request $request, Course $course, User $student, Certificates $certificates): RedirectResponse
    {
        $certificates->revoke(Certificate::ownedBy($student, $course) ?? abort(404), $request->user());

        return $this->done($course, 'info', __('cert.revoked_done'));
    }

    public function restore(Course $course, User $student, Certificates $certificates): RedirectResponse
    {
        $certificates->restore(Certificate::ownedBy($student, $course) ?? abort(404));

        return $this->done($course, 'info', __('cert.restored_done'));
    }

    private static function mayCreate(Request $request): bool
    {
        return $request->user()->can('users.manage') || config('splearn.teachers_create_accounts');
    }

    /** @return array{string, string|null} */
    private static function nameAndEmail(string $line): array
    {
        $name = '';
        $email = null;
        foreach (preg_split('/[;,\t]/', $line) ?: [] as $cell) {
            $cell = trim($cell, " \t\"'");
            if ($email === null && filter_var($cell, FILTER_VALIDATE_EMAIL) && strlen($cell) <= 190) {
                $email = mb_strtolower($cell);
            } elseif ($name === '') {
                $name = $cell;
            }
        }

        return [$name, $email];
    }

    /** Excel on Windows saves CSV files in Windows-1252. */
    private static function utf8(string $text): string
    {
        $text = (string) preg_replace('/^\xEF\xBB\xBF/', '', $text);

        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    /** The first ones of a list, for a message. Null when it is empty. */
    private static function some(string $message, array $list): ?string
    {
        return $list ? __($message, ['list' => implode(', ', array_slice($list, 0, 20)).(count($list) > 20 ? ' …' : '')]) : null;
    }

    private function done(Course $course, string $type, string $message, ?string $warning = null): RedirectResponse
    {
        return to_route('participants.index', $course->slug)->with('flash', ['type' => $type, 'message' => $message])->with('warning', $warning);
    }
}

<?php

namespace App\Http\Controllers;

use App\Courses\Course;
use App\Courses\DropoutRisk;
use App\Courses\Grades;
use App\Courses\Reports;
use App\Models\User;
use App\Support\Csv;
use App\Support\Notifications;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Reports of one course, for who teaches it. */
class ReportController extends Controller
{
    public const SECTIONS = ['summary', 'risk', 'progress', 'lessons', 'activity', 'certificates'];

    /** Weeks of each period. */
    public const PERIODS = ['all' => 20, '3m' => 13, '1m' => 4];

    public const ORDERS = ['progress', 'name', 'last'];

    public function __construct(private readonly Reports $reports) {}

    public function show(Request $request, Course $course, Grades $grades, string $section = 'summary'): View|Response
    {
        $request->session()->put('course', $course->slug);
        $students = $this->reports->students($course);
        if ($request->query('export') === 'csv') {
            return self::csv($course, $students);
        }

        $period = isset(self::PERIODS[$p = self::text($request, 'period')]) ? $p : 'all';
        $order = in_array($o = self::text($request, 'sort'), self::ORDERS, true) ? $o : 'progress';
        $weeks = Reports::weeks(self::PERIODS[$period]);
        $data = ['course' => $course, 'section' => $section, 'students' => $students, 'period' => $period, 'order' => $order, 'weeks' => $weeks, 'chart' => null];

        if ($students->isEmpty() && $section !== 'certificates') {
            return view('reports.empty', $data);
        }
        if (in_array($section, ['summary', 'risk'], true)) {
            $data['risk'] = DropoutRisk::assess($course, $students, $grades->gradebook($course));
        }
        if (in_array($section, ['summary', 'lessons'], true)) {
            $data['lessons'] = $this->reports->lessons($course);
        }
        if (in_array($section, ['summary', 'progress', 'activity'], true)) {
            $data['students'] = $students = self::sorted($students, $order);
            $data['chart'] = $this->chart($course, $weeks, $students);
        }

        return view("reports.$section", $data + match ($section) {
            'summary' => ['kpis' => self::kpis($students)],
            'risk' => ['reminded' => self::remindedToday($course)],
            'certificates' => ['certificates' => $this->reports->certificates($course)],
            default => [],
        });
    }

    /** A notification and an e-mail to a student who may give up: one a day at most. */
    public function remind(Request $request, Course $course, int $student): RedirectResponse
    {
        $user = $this->reports->students($course)->firstWhere('id', $student) ?? abort(404);
        $back = to_route('reports.show', [$course->slug, 'risk']);
        if (in_array($student, self::remindedToday($course), true)) {
            return $back->with('flash', ['type' => 'warning', 'message' => __('risk.already_reminded')]);
        }
        Notifications::send(User::findOrFail($student), 'reminder', ['course' => $course->slug, 'teacher' => $request->user()->name]);

        return $back->with('flash', ['type' => 'success', 'message' => __('risk.reminded', ['name' => $user->name])]);
    }

    /** @return list<int> ids of the students */
    private static function remindedToday(Course $course): array
    {
        return DB::table('notifications')->where('type', 'reminder')->where('created_at', '>=', today())
            ->where('params->course', $course->slug)->pluck('user_id')->map(intval(...))->all();
    }

    private static function sorted(Collection $students, string $order): Collection
    {
        return match ($order) {
            'name' => $students,                          // as Reports::students() gives them
            'last' => $students->sortByDesc('last_at')->values(),
            default => $students->sortBy([['progress', 'desc'], ['last_at', 'desc']])->values(),
        };
    }

    /** @return list<array{label: string, icon: string, value: string, note: string, warn: bool}> */
    private static function kpis(Collection $students): array
    {
        $idle = $students->map(fn (User $s) => DropoutRisk::daysSince($s->getAttribute('last_at')) ?? PHP_INT_MAX);
        $stopped = $idle->filter(fn (int $days) => $days > 14)->count();

        return [
            ['label' => __('report.k_students'), 'icon' => 'bi-people', 'value' => fmt_number($students->count()), 'warn' => false,
                'note' => __('report.k_active7', ['n' => $idle->filter(fn (int $days) => $days <= 7)->count()])],
            ['label' => __('report.k_avg'), 'icon' => 'bi-graph-up', 'value' => round((float) $students->avg('progress')).'%', 'warn' => false,
                'note' => __('report.k_minutes', ['n' => fmt_number((int) round($students->sum('seconds') / 60))])],
            ['label' => __('report.k_finished'), 'icon' => 'bi-check2-circle', 'value' => fmt_number($students->where('progress', 100)->count()), 'warn' => false,
                'note' => __('report.k_certs', ['n' => $students->whereNotNull('certificate')->count()])],
            ['label' => __('report.k_idle'), 'icon' => 'bi-hourglass-split', 'value' => fmt_number($stopped), 'warn' => $stopped > 0, 'note' => __('report.k_idle_note')],
        ];
    }

    /** What assets/js/reports.js draws. */
    private function chart(Course $course, array $weeks, Collection $students): array
    {
        $weekly = $this->reports->weekly($course, $weeks);

        return [
            'labels' => $weeks,
            'charts' => [
                'activity' => [
                    ['name' => __('report.s_active'), 'values' => $weekly['active'], 'color' => '--primary'],
                    ['name' => __('report.s_completed'), 'values' => $weekly['completed'], 'color' => '--accent'],
                ],
                'minutes' => [['name' => __('report.s_minutes'), 'values' => $weekly['minutes'], 'color' => '--primary']],
            ],
            'sparks' => $students->map(fn (User $s) => $weekly['students'][$s->id] ?? array_fill(0, count($weeks), 0))->all(),
        ];
    }

    private static function csv(Course $course, Collection $students): Response
    {
        $total = count($course->lessonIds());

        return Csv::download("progress-$course->slug",
            array_map(__(...), ['report.csv_name', 'report.csv_email', 'participants.col_since', 'report.csv_done', 'participants.col_progress', 'report.csv_minutes', 'admin.col_last', 'cert.code']),
            $students->map(fn (User $s) => [
                $s->name, $s->email, substr((string) $s->getAttribute('enrolled_at'), 0, 10), $s->getAttribute('done')."/$total", $s->getAttribute('progress').'%',
                (int) round($s->getAttribute('seconds') / 60), substr((string) $s->getAttribute('last_at'), 0, 10), $s->getAttribute('certificate') ? implode('-', str_split($s->getAttribute('certificate'), 4)) : '',
            ]));
    }
}

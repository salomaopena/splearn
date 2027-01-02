<?php

namespace App\Support;

use App\Courses\CourseRepository;
use App\Mail\NotificationMail;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;

use function Illuminate\Support\defer;

/**
 * The bell in the top bar (table "notifications") and, unless the user turned it off, an e-mail.
 * The text is "notif.<type>" in lang/*.json, written in the language of who reads it.
 */
class Notifications
{
    /** Icon, route and whether it receives the course. The first route that exists is used: some pages come in later stages. */
    private const TYPES = [
        'enroll_request' => ['bi-person-plus', ['participants.index', 'courses.show']],
        'enroll_added' => ['bi-door-open', ['courses.show']],
        'enroll_removed' => ['bi-door-closed', ['courses.index']],
        'cert_issued' => ['bi-award', ['certificates.index', 'courses.show']],
        'cert_revoked' => ['bi-x-octagon', ['certificates.index', 'courses.show']],
        'cert_restored' => ['bi-award', ['certificates.index', 'courses.show']],
        'reminder' => ['bi-alarm', ['lessons.show']],
    ];

    private const WITH_COURSE = ['participants.index', 'courses.show', 'lessons.show'];

    /** Saves a notification and sends the e-mail after the page is answered, so nobody waits for the mail server. */
    public static function send(User $user, string $type, array $params = [], bool $mail = true): void
    {
        DB::table('notifications')->insert([
            'user_id' => $user->id, 'type' => $type, 'params' => json_encode($params, JSON_UNESCAPED_UNICODE),
        ]);
        if ($mail && $user->isActive() && $user->notify_email) {
            $languages = config('splearn.languages');
            $mail = (new NotificationMail($user->name, $type, $params))->locale(isset($languages[$user->lang]) ? $user->lang : config('app.locale'));
            defer(fn () => Mail::to($user->email)->send($mail));
        }
    }

    /** In the current language. A course slug becomes the title of the course. */
    public static function text(string $type, array $params): string
    {
        $params = array_map('strval', array_filter($params, 'is_scalar'));
        if ($course = app(CourseRepository::class)->all()[$params['course'] ?? ''] ?? null) {
            $params['course'] = $course->title();
        }

        return __(str_contains($type, '.') ? $type : "notif.$type", $params);
    }

    public static function icon(string $type): string
    {
        return self::TYPES[$type][0] ?? 'bi-bell';
    }

    /**
     * The page it is about: route name and parameters. It comes from the type and not from the column "link", which has
     * addresses from before Laravel.
     *
     * @return array{string, array<string, string>}
     */
    public static function target(string $type, array $params): array
    {
        $course = $params['course'] ?? null;
        foreach (self::TYPES[$type][1] ?? [] as $name) {
            $needs = in_array($name, self::WITH_COURSE, true);
            if (Route::has($name) && (! $needs || is_string($course))) {
                return [$name, $needs ? ['course' => $course] : []];
            }
        }

        return ['notifications.index', []];
    }

    public static function unread(User $user): int
    {
        return DB::table('notifications')->where('user_id', $user->id)->whereNull('read_at')->count();
    }
}

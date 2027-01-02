<?php

namespace App\Support;

use App\Courses\Course;
use App\Courses\Enrolments;
use App\Courses\Grades;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** The menus of the signed-in user, from config/menus.php and the user's permissions. */
class Menu
{
    /** @return list<array{id: string, label: string, icon: string, href: string, active: bool, count: int, fixed: bool, staff: bool}> */
    public static function items(string $menu, User $user, ?Course $course): array
    {
        $items = [];
        foreach (config("menus.$menu", []) as $item) {
            $needsCourse = ! empty($item['course']);
            if ((isset($item['perm']) && ! $user->can($item['perm'])) || ($needsCourse && ! $course) || ! Route::has($item['route'])) {
                continue;
            }
            $items[] = [
                'id' => $item['id'],
                'label' => __($item['label']),
                'icon' => $item['icon'],
                'href' => route($item['route'], $needsCourse ? [$course->slug] : []),
                'active' => request()->routeIs($item['route'], "{$item['id']}.*"),
                'count' => $course ? self::count($item['id'], $user, $course) : 0,
                'fixed' => ! empty($item['fixed']),
                'staff' => isset($item['perm']),
            ];
        }

        return $items;
    }

    private static function count(string $id, User $user, Course $course): int
    {
        return match ($id) {
            'lessons' => count($course->lessonIds()),
            'quizzes' => count(app(Enrolments::class)->isStaff($user) ? $course->quizzes() : app(Grades::class)->pending($user, $course)),
            'participants' => app(Enrolments::class)->pending($course)->count(),
            default => 0,
        };
    }

    /**
     * Tabs under the top bar. Who has few pages sees them all; with more than the limit only the fixed ones stay.
     * Any other page shows up while it is open and then leaves.
     */
    public static function bar(array $tabs, array $drawer): array
    {
        if (count($tabs) > config('splearn.menu_bar_max')) {
            $tabs = array_filter($tabs, fn ($t) => $t['fixed'] || $t['active']);
        }
        if (! array_filter($tabs, fn ($t) => $t['active'])) {
            array_push($tabs, ...array_slice(array_filter($drawer, fn ($t) => $t['active']), 0, 1));
        }

        return array_values($tabs);
    }
}

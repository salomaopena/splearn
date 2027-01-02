<?php

namespace App\View;

use App\Courses\CourseRepository;
use App\Courses\Enrolments;
use App\Support\Menu;
use App\Support\Notifications;
use Illuminate\View\View;

/** Menus and current course, for every page of who is signed in. */
class LayoutComposer
{
    public function __construct(private readonly CourseRepository $courses, private readonly Enrolments $enrolments) {}

    public function compose(View $view): void
    {
        $user = request()->user();
        $visible = $this->courses->visibleTo($user);
        $mine = array_filter($visible, fn ($c) => $this->enrolments->hasAccess($user, $c));

        // The course opened last; then the default one, if the user follows it; then any other.
        $default = config('splearn.default_course');
        $current = $visible[session('course')] ?? $mine[$default] ?? array_values($mine)[0] ?? $visible[$default] ?? array_values($visible)[0] ?? null;

        $tabs = Menu::items('tabs', $user, $current);
        $drawer = Menu::items('drawer', $user, $current);
        $languages = array_keys(config('splearn.languages'));
        $view->with([
            'user' => $user,
            'unread' => Notifications::unread($user),
            'current' => $current,
            'mine' => array_slice($mine, 0, 6),
            'tabs' => $tabs,
            'drawer' => $drawer,
            'bar' => Menu::bar($tabs, $drawer),
            'nextLang' => $languages[(array_search(app()->getLocale(), $languages, true) + 1) % count($languages)],
        ]);
    }
}

<?php

/*
 * Every menu of the layout. 'label' is a translation key, 'route' a route name, 'perm' (optional) a permission.
 * The hamburger menu has everything. The bar under the top bar always has the 'fixed' tabs, and any other page only
 * while it is open (App\Support\Menu::bar). Keep at most 6 fixed.
 * 'course' => true: the route receives the current course.
 */

return [
    'drawer' => [
        ['id' => 'catalog', 'label' => 'drawer.catalog', 'icon' => 'bi-collection-play', 'route' => 'courses.index'],
        ['id' => 'certificates', 'label' => 'drawer.certificates', 'icon' => 'bi-award', 'route' => 'certificates.index'],
        ['id' => 'device', 'label' => 'drawer.device', 'icon' => 'bi-phone', 'route' => 'device'],
        // With a permission: group "Management".
        ['id' => 'admin_users', 'label' => 'drawer.admin_users', 'icon' => 'bi-person-gear', 'route' => 'admin.users', 'perm' => 'users.manage'],
        ['id' => 'admin_mail', 'label' => 'drawer.admin_mail', 'icon' => 'bi-envelope-at', 'route' => 'admin.mail', 'perm' => 'mail.manage'],
    ],

    'tabs' => [
        ['id' => 'overview', 'label' => 'tab.overview', 'icon' => 'bi-house-door', 'route' => 'courses.show', 'course' => true, 'fixed' => true],
        ['id' => 'lessons', 'label' => 'tab.lessons', 'icon' => 'bi-play-btn', 'route' => 'lessons.show', 'course' => true, 'fixed' => true],
        ['id' => 'quizzes', 'label' => 'tab.quizzes', 'icon' => 'bi-patch-question', 'route' => 'quizzes.index', 'course' => true, 'fixed' => true],
        ['id' => 'grades', 'label' => 'tab.grades', 'icon' => 'bi-journal-check', 'route' => 'grades.index', 'perm' => 'grades.manage', 'course' => true, 'fixed' => true],
        ['id' => 'participants', 'label' => 'tab.participants', 'icon' => 'bi-people', 'route' => 'participants.index', 'perm' => 'participants.view', 'course' => true, 'fixed' => true],
        ['id' => 'reports', 'label' => 'tab.reports', 'icon' => 'bi-graph-up', 'route' => 'reports.show', 'perm' => 'reports.view', 'course' => true, 'fixed' => true],
    ],
];

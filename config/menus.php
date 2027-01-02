<?php
/**
 * Every menu of the layout lives here.
 * 'label' is a translation key (see lang/*.json); 'href' is relative to the project root.
 * 'perm' (optional) hides the item from users without that permission (config/roles.php);
 * the page itself must also check it (render_page 'permission').
 * 'count' (optional): a number, or the name of a live counter: 'lessons' (lessons of the current course),
 *   'pending' (enrollment requests waiting in the current course),
 *   'quizzes' (quizzes the signed-in user has not passed yet; staff see how many quizzes the course has). See menu_count() in includes/layout.php.
 * 'placeholder' => true: a section not built yet (pages/tab.php shows an empty page). Hidden unless
 *   config/app.php 'show_placeholders' is true, so people do not open empty pages.
 * Active plugins add their own items (plugin.json "menus"); see includes/plugins.php plugin_menus().
 */
return [
    // The hamburger menu (includes/partials/drawer.php) has every page: these links and the pages of the course below.
    // General links. Those with 'perm' go to the group "Management".
    'drawer' => [
        ['id' => 'catalog',      'label' => 'drawer.catalog',      'icon' => 'bi-collection-play',   'href' => 'pages/courses.php'],
        ['id' => 'calendar',     'label' => 'drawer.calendar',     'icon' => 'bi-calendar3',         'href' => 'pages/tab.php?id=assignments', 'placeholder' => true],
        ['id' => 'messages',     'label' => 'drawer.messages',     'icon' => 'bi-chat-dots',         'href' => 'pages/tab.php?id=forum', 'placeholder' => true],
        ['id' => 'certificates', 'label' => 'drawer.certificates', 'icon' => 'bi-award',             'href' => 'pages/certificates.php'],
        ['id' => 'device',       'label' => 'drawer.device',       'icon' => 'bi-phone',             'href' => 'pages/offline.php'],
        ['id' => 'help',         'label' => 'drawer.help',         'icon' => 'bi-question-circle',   'href' => 'pages/tab.php?id=materials', 'placeholder' => true],
        ['id' => 'admin_users',  'label' => 'drawer.admin_users',  'icon' => 'bi-person-gear',       'href' => 'pages/admin/users.php', 'perm' => 'users.manage'],
        ['id' => 'admin_plugins','label' => 'drawer.admin_plugins','icon' => 'bi-plug',              'href' => 'pages/admin/plugins.php', 'perm' => 'plugins.manage'],
        ['id' => 'admin_themes', 'label' => 'drawer.admin_themes', 'icon' => 'bi-palette',           'href' => 'pages/admin/themes.php',  'perm' => 'themes.manage'],
        ['id' => 'admin_mail',   'label' => 'drawer.admin_mail',   'icon' => 'bi-envelope-at',       'href' => 'pages/admin/mail.php',    'perm' => 'mail.manage'],
    ],

    // Pages of the current course. All are in the hamburger menu; those with 'fixed' are always in the bar under the top bar,
    // and the others show up there only while they are open (menu_bar() in includes/layout.php). Keep at most 6 fixed.
    'tabs' => [
        ['id' => 'overview',     'label' => 'tab.overview',     'icon' => 'bi-house-door',        'href' => 'pages/overview.php', 'fixed' => true],
        ['id' => 'lessons',      'label' => 'tab.lessons',      'icon' => 'bi-play-btn',          'href' => 'pages/lessons.php',             'count' => 'lessons', 'fixed' => true],
        ['id' => 'assignments',  'label' => 'tab.assignments',  'icon' => 'bi-clipboard-check',   'href' => 'pages/tab.php?id=assignments',  'placeholder' => true],
        ['id' => 'quizzes',      'label' => 'tab.quizzes',      'icon' => 'bi-patch-question',    'href' => 'pages/quizzes.php',             'count' => 'quizzes', 'fixed' => true],
        ['id' => 'forum',        'label' => 'tab.forum',        'icon' => 'bi-chat-square-text',  'href' => 'pages/tab.php?id=forum',        'placeholder' => true],
        ['id' => 'materials',    'label' => 'tab.materials',    'icon' => 'bi-folder2-open',      'href' => 'pages/tab.php?id=materials',    'placeholder' => true],
        ['id' => 'grades',       'label' => 'tab.grades',       'icon' => 'bi-journal-check',     'href' => 'pages/grades.php',              'perm' => 'grades.manage', 'fixed' => true],
        ['id' => 'participants', 'label' => 'tab.participants', 'icon' => 'bi-people',            'href' => 'pages/participants.php',        'perm' => 'participants.view', 'count' => 'pending', 'fixed' => true],
        ['id' => 'reports',      'label' => 'tab.reports',      'icon' => 'bi-graph-up',          'href' => 'pages/reports.php',             'perm' => 'reports.view', 'fixed' => true],
        ['id' => 'settings',     'label' => 'tab.settings',     'icon' => 'bi-pencil-square',     'href' => 'pages/course-edit.php',         'perm' => 'course.edit'],
    ],

    // Side menus, one per section that has one.
    'sidebars' => [
        'reports' => [
            ['id' => 'summary',      'label' => 'side.summary',      'href' => 'pages/reports.php?sec=summary'],
            ['id' => 'risk',         'label' => 'side.risk',         'href' => 'pages/reports.php?sec=risk'],
            ['id' => 'progress',     'label' => 'side.progress',     'href' => 'pages/reports.php?sec=progress'],
            ['id' => 'lessons',      'label' => 'side.lessons',      'href' => 'pages/reports.php?sec=lessons'],
            ['id' => 'activity',     'label' => 'side.activity',     'href' => 'pages/reports.php?sec=activity'],
            ['id' => 'certificates', 'label' => 'side.certificates', 'href' => 'pages/reports.php?sec=certificates'],
        ],
    ],
];

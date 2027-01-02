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
        ['id' => 'device', 'label' => 'drawer.device', 'icon' => 'bi-phone', 'route' => 'device'],
    ],

    'tabs' => [
        ['id' => 'overview', 'label' => 'tab.overview', 'icon' => 'bi-house-door', 'route' => 'courses.show', 'course' => true, 'fixed' => true],
        ['id' => 'lessons', 'label' => 'tab.lessons', 'icon' => 'bi-play-btn', 'route' => 'lessons.show', 'course' => true, 'fixed' => true],
    ],
];

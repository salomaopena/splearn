<?php
/**
 * Class groups and calendar. Only listeners here: no output.
 * A student in a group follows the group's dates: the course page, the "at risk" report and the calendar use them.
 * @var array $plugin this plugin's manifest
 */
require_once APP_ROOT . '/includes/course.php';
require_once __DIR__ . '/lib.php';

hook_on('course.dates', function (?array $dates, array $ctx): ?array {
    if (!empty($ctx['user_id']) && ($g = cohort_of((int) $ctx['user_id'], (string) $ctx['course']))) {
        return ['starts' => $g['starts'], 'ends' => $g['ends']];
    }
    return $dates;
});

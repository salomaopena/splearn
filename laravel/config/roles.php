<?php

/*
 * What each role may do. Pages and menus ask for a permission ("can"), never for a role,
 * so a new role only needs a line here. '*' means every permission.
 */

$student = [
    'course.view',
    'progress.own',
];

$teacher = [
    ...$student,
    'reports.view',
    'participants.view',
    'grades.manage',
    'course.edit',            // opens every course without enrolling
    'enrollments.manage',
];

return [
    'student' => $student,
    'teacher' => $teacher,
    'admin' => ['*'],
];

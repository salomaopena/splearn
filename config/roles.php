<?php
/**
 * What each role may do. Pages and menus ask for a permission, never for a role,
 * so a new role (e.g. "tutor") only needs a line here.
 * '*' means every permission.
 */
$student = [
    'course.view',       // overview, lessons, materials, forum
    'progress.own',      // save own progress and notes
];

$teacher = array_merge($student, [
    'reports.view',      // class reports
    'participants.view', // list of students
    'grades.manage',
    'course.edit',       // course editor; opens every course without enrolling
    'enrollments.manage', // add, approve and remove students in a course
]);

return [
    'student' => $student,
    'teacher' => $teacher,
    'admin'   => ['*'],  // includes users.manage, plugins.manage, themes.manage, mail.manage
    // Plugins add permissions to roles in their plugin.json ("permissions").
];

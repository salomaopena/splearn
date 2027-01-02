<?php
/**
 * Courses from the command line (courses are folders courses/<slug>/, see docs/COURSES.md).
 *
 *   php tools/courses.php list
 *   php tools/courses.php new <slug> ["Título em português"] ["English title"]
 *       Creates courses/<slug>/course.json as a draft with one module and one lesson to edit
 *       (same as "New course" in the interface: includes/course_editor.php).
 *       Drafts are visible only to users with "course.edit" (teachers, admins).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/includes/helpers.php';
require APP_ROOT . '/includes/course_editor.php';

switch ($argv[1] ?? 'list') {
    case 'list':
        $all = courses_all();
        if (!$all) {
            echo "No courses in courses/.\n";
        }
        foreach ($all as $slug => $c) {
            $state = $c['_errors'] ? 'INVALID' : $c['status'];
            $n     = $c['_errors'] ? '-' : count(course_lessons($c));
            printf("%-32s %-10s %3s lessons  %s\n", $slug, $state, $n, $c['_errors'] ? '' : tr($c['title']));
            foreach ($c['_errors'] as $err) {
                echo "    ! $err\n";
            }
        }
        break;

    case 'new':
        $slug = $argv[2] ?? '';
        $pt   = $argv[3] ?? 'Novo curso';
        $problems = course_create($slug, ['pt' => $pt, 'en' => $argv[4] ?? $pt]);
        if ($problems) {
            $why = ['editor.err_slug' => 'slug: lowercase letters, digits and -, e.g. python-para-dados',
                    'editor.err_slug_taken' => "courses/$slug already exists.",
                    'editor.err_not_writable' => 'courses/ is not writable.'];
            exit("Usage: php tools/courses.php new <slug> [\"Título\"] [\"Title\"]
" . ($why[$problems[0]] ?? $problems[0]) . "
");
        }
        echo "Created courses/$slug/ (draft, with a sample video).
";
        echo "Next: edit it in the interface (Edit course tab, pages/course-edit.php?course=$slug)
";
        echo "or in courses/$slug/course.json, then set \"status\": \"published\" and run php tools/check.php.
";
        break;

    default:
        exit("Usage: php tools/courses.php list | new <slug> [\"Título\"] [\"Title\"]\n");
}

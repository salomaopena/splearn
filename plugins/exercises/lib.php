<?php
/**
 * Code exercises: data access, the test format and the rules.
 *
 * Where code runs: only in the student's browser, inside a sandboxed iframe (no cookies, no access to the site)
 * and a Web Worker that is stopped after a time limit. The server never runs submitted code.
 * Consequence: the browser reports which tests passed, so a determined student can fake a result. Exercises are
 * practice: they are not part of the course grade or the certificate. Teachers can read every submission.
 *
 * Tests, one per line in the editor (stored as JSON):
 *   Name of the test :: expression      the expression must be true after the student's code runs
 *   Name of the test => expected output  what the program prints must be exactly this (\n for new lines)
 *   # comment
 */

const EXERCISES_LANGS      = ['html', 'js', 'python'];
const EXERCISES_MAX_TESTS  = 30;
const EXERCISES_MAX_CODE   = 65535;            // bytes of a submission
const EXERCISES_RATE       = 40;               // submissions per user every 10 minutes
const EXERCISES_EXPLAIN    = [30, 2000];       // exam mode: length of "explain your code" (min, max characters)
/** Texts the browser runner needs (exercises.<key>). */
const EXERCISES_JS_KEYS    = ['all_pass', 'condition', 'done', 'draft_saved', 'expected', 'fail', 'got', 'line', 'loading_python', 'no_output',
                              'no_tests', 'pass', 'python_fail', 'running', 'save_fail', 'saved_first', 'saved_ok', 'saved_pass',
                              'some_fail', 'timeout', 'too_long', 'with_starter',
                              'explain_short', 'paste_blocked'];

/** Starter code of a new exercise, per language. */
function exercises_default_starter(string $lang): string
{
    return match ($lang) {
        'html'   => "<!DOCTYPE html>\n<html lang=\"pt\">\n<head>\n  <style>\n\n  </style>\n</head>\n<body>\n\n</body>\n</html>\n",
        'js'     => "function soma(a, b) {\n  // escreve aqui\n}\n",
        default  => "def soma(a, b):\n    # escreve aqui\n    pass\n",
    };
}

/**
 * Parses the tests typed by the teacher. Returns [tests, errors].
 * @return array{0: list<array{name: string, type: string, code?: string, expect?: string}>, 1: list<string>}
 */
function exercises_parse_tests(string $text, string $lang): array
{
    $tests = $errors = [];
    foreach (preg_split('/\R/', $text) as $n => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $isExpr = str_contains($line, '::');
        $isOut  = !$isExpr && str_contains($line, '=>');
        if (!$isExpr && !$isOut) {
            $errors[] = t('exercises.err_test_line', ['n' => $n + 1]);
            continue;
        }
        [$name, $rest] = array_map('trim', explode($isExpr ? '::' : '=>', $line, 2));
        if ($name === '' || $rest === '' || mb_strlen($line) > 500) {
            $errors[] = t('exercises.err_test_line', ['n' => $n + 1]);
            continue;
        }
        if ($isOut && $lang === 'html') {
            $errors[] = t('exercises.err_test_output_html', ['n' => $n + 1]);
            continue;
        }
        $tests[] = $isExpr
            ? ['name' => $name, 'type' => 'expr', 'code' => $rest]
            : ['name' => $name, 'type' => 'output', 'expect' => str_replace('\n', "\n", $rest)];
    }
    if (!$tests && !$errors) {
        $errors[] = t('exercises.err_tests');
    }
    if (count($tests) > EXERCISES_MAX_TESTS) {
        $errors[] = t('exercises.err_tests_many', ['n' => EXERCISES_MAX_TESTS]);
    }
    return [$tests, $errors];
}

/** The tests back as editor text. */
function exercises_tests_text(array $tests): string
{
    return implode("\n", array_map(fn($t) => $t['type'] === 'expr'
        ? "{$t['name']} :: {$t['code']}"
        : "{$t['name']} => " . str_replace("\n", '\n', $t['expect']), $tests));
}

/** Exercises of a course with the user's best result. Teachers also get drafts. */
function exercises_list(string $slug, int $userId, bool $drafts = false): array
{
    $stmt = db()->prepare('SELECT e.id, e.title, e.lang, e.lesson_id, e.position, e.published, e.exam,
            (SELECT MAX(s.passed) FROM exercises_submissions s WHERE s.exercise_id = e.id AND s.user_id = ?) AS passed,
            (SELECT MAX(s.score) FROM exercises_submissions s WHERE s.exercise_id = e.id AND s.user_id = ?) AS best,
            (SELECT COUNT(DISTINCT s.user_id) FROM exercises_submissions s JOIN users u ON u.id = s.user_id AND u.role = \'student\'
              WHERE s.exercise_id = e.id AND s.passed = 1) AS solvers
        FROM exercises_items e WHERE e.course_slug = ?' . ($drafts ? '' : ' AND e.published = 1') . '
        ORDER BY e.position, e.id');
    $stmt->execute([$userId, $userId, $slug]);
    return $stmt->fetchAll();
}

/** One exercise of the course (published only, unless $drafts), with its tests decoded. */
function exercises_find(int $id, string $slug, bool $drafts = false): ?array
{
    $stmt = db()->prepare('SELECT * FROM exercises_items WHERE id = ? AND course_slug = ?' . ($drafts ? '' : ' AND published = 1'));
    $stmt->execute([$id, $slug]);
    $ex = $stmt->fetch();
    if (!$ex) {
        return null;
    }
    $ex['tests'] = json_decode($ex['tests'], true) ?: [];
    return $ex;
}

/** Latest submission and whether the user ever passed. */
function exercises_mine(int $exerciseId, int $userId): array
{
    $stmt = db()->prepare('SELECT code, passed, score, results, created_at FROM exercises_submissions
                            WHERE exercise_id = ? AND user_id = ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$exerciseId, $userId]);
    $last = $stmt->fetch() ?: null;
    $stmt = db()->prepare('SELECT COUNT(*) AS n, MAX(passed) AS passed FROM exercises_submissions WHERE exercise_id = ? AND user_id = ?');
    $stmt->execute([$exerciseId, $userId]);
    $sum = $stmt->fetch();
    return ['last' => $last, 'count' => (int) $sum['n'], 'passed' => (bool) $sum['passed']];
}

/** Submissions in the last 10 minutes (SQL clock: PHP and the database may be in different time zones). */
function exercises_recent(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM exercises_submissions WHERE user_id = ? AND created_at > NOW() - INTERVAL 600 SECOND');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/**
 * Stores a submission. $results: one boolean per test, as reported by the browser.
 * Returns ['passed' => bool, 'score' => int, 'first' => bool] (first = passed for the first time).
 */
function exercises_store(array $ex, int $userId, string $code, array $results, ?string $explanation = null, ?array $signals = null): array
{
    $n      = count($ex['tests']);
    $ok     = array_values(array_map(fn($v) => $v === true, array_slice(array_pad($results, $n, false), 0, $n)));
    $right  = count(array_filter($ok));
    $passed = $n > 0 && $right === $n;
    $score  = $n ? (int) round($right / $n * 100) : 0;
    $before = exercises_mine((int) $ex['id'], $userId)['passed'];
    db()->prepare('INSERT INTO exercises_submissions (exercise_id, user_id, code, passed, score, results, explanation, signals) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$ex['id'], $userId, $code, $passed ? 1 : 0, $score, json_encode($ok), $explanation, $signals ? json_encode($signals) : null]);
    if ($passed && !$before) {
        hook_emit('exercise.passed', ['user_id' => $userId, 'course' => $ex['course_slug'], 'exercise' => (int) $ex['id']]);
    }
    return ['passed' => $passed, 'score' => $score, 'first' => $passed && !$before];
}

/* ---------- Exam mode ----------
   Deterrents and hints, not proof: the browser reports them, so a determined student can avoid them. */

/** The student's exam on this exercise (null before "Start"). "seconds" uses the database clock. */
function exercises_exam(int $exerciseId, int $userId): ?array
{
    $stmt = db()->prepare('SELECT pastes, leaves, typed, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS seconds
                             FROM exercises_exam WHERE exercise_id = ? AND user_id = ?');
    $stmt->execute([$exerciseId, $userId]);
    $row = $stmt->fetch();
    return $row ? array_map('intval', $row) : null;
}

/** Starts the clock (once: starting again keeps the first time). */
function exercises_exam_start(int $exerciseId, int $userId): void
{
    db()->prepare('INSERT IGNORE INTO exercises_exam (exercise_id, user_id) VALUES (?, ?)')->execute([$exerciseId, $userId]);
}

/** Adds what the browser saw since its last report. */
function exercises_exam_add(int $exerciseId, int $userId, array $seen): void
{
    $n = fn(string $k, int $max) => max(0, min($max, (int) (is_numeric($seen[$k] ?? 0) ? ($seen[$k] ?? 0) : 0)));
    db()->prepare('UPDATE exercises_exam SET pastes = pastes + ?, leaves = leaves + ?, typed = typed + ? WHERE exercise_id = ? AND user_id = ?')
        ->execute([$n('pastes', 1000), $n('leaves', 1000), $n('typed', EXERCISES_MAX_CODE), $exerciseId, $userId]);
}

/** Exam counters of every student of an exercise: user id → row. */
function exercises_exam_all(int $exerciseId): array
{
    $stmt = db()->prepare('SELECT user_id, pastes, leaves, typed, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS seconds
                             FROM exercises_exam WHERE exercise_id = ?');
    $stmt->execute([$exerciseId]);
    return array_column($stmt->fetchAll(), null, 'user_id');
}

/** Per student of the course: tries, best score, passed, last code (for teachers). */
function exercises_results(array $ex): array
{
    $stmt = db()->prepare("SELECT u.id, u.name, u.email,
            COUNT(s.id) AS tries, MAX(s.score) AS best, MAX(s.passed) AS passed, MAX(s.created_at) AS last_at,
            MAX(s.id) AS last_id
        FROM enrollments e
        JOIN users u ON u.id = e.user_id AND u.role = 'student'
        LEFT JOIN exercises_submissions s ON s.user_id = u.id AND s.exercise_id = ?
        WHERE e.course_slug = ? AND e.status = 'active'
        GROUP BY u.id, u.name, u.email
        ORDER BY passed DESC, best DESC, u.name");
    $stmt->execute([$ex['id'], $ex['course_slug']]);
    $rows = $stmt->fetchAll();
    $last = db()->prepare('SELECT code, explanation, signals FROM exercises_submissions WHERE id = ?');
    foreach ($rows as &$row) {
        $last->execute([(int) $row['last_id']]);
        $row += $last->fetch() ?: ['code' => null, 'explanation' => null, 'signals' => null];
    }
    return $rows;
}

/** Published exercises linked to a lesson. */
function exercises_for_lesson(string $slug, string $lessonId, int $userId): array
{
    return array_values(array_filter(exercises_list($slug, $userId), fn($e) => $e['lesson_id'] === $lessonId));
}

/** Short text with paragraphs and `code`, escaped. */
function exercises_text_html(string $text): string
{
    $html = '';
    foreach (preg_split("/\R{2,}/", trim($text)) as $para) {
        if (preg_match('/^```\w*\R(.*?)\R?```$/s', $para, $m)) {
            $html .= '<pre class="ex-pre"><code>' . e($m[1]) . '</code></pre>';
            continue;
        }
        $html .= '<p>' . preg_replace('/`([^`\n]+)`/', '<code>$1</code>', nl2br(e($para), false)) . '</p>';
    }
    return $html;
}

/** Label of a language. */
function exercises_lang_label(string $lang): string
{
    return ['html' => 'HTML/CSS', 'js' => 'JavaScript', 'python' => 'Python'][$lang] ?? $lang;
}

<?php
/**
 * Quizzes with automatic grading. Each module of a course may end with one quiz, kept in course.json:
 *
 *   "modules": [{ ..., "quiz": {
 *       "id": "m1-quiz", "title": {"pt": "...", "en": "..."},
 *       "pass": 50,          // percentage needed to pass (default 50)
 *       "attempts": 3,       // 0 = unlimited (default 0); the best attempt counts
 *       "questions": [
 *         { "id": "q1", "type": "single",    "text": {...}, "options": [{...}, {...}], "answer": 1 },
 *         { "id": "q2", "type": "multiple",  "text": {...}, "options": [...],         "answer": [0, 2] },
 *         { "id": "q3", "type": "truefalse", "text": {...},                           "answer": true },
 *         { "id": "q4", "type": "short",     "text": {...},                           "answer": ["HTTP", "protocolo HTTP"] }
 *       ] } }]
 *
 * Answers never leave the server: pages get the questions through quiz_public(), grading happens in quiz_grade().
 * Option indexes start at 0. "explain" (optional, per question) is shown after the student passes or runs out
 * of attempts. Attempts are stored in `quiz_attempts` (database/migrations/008_quizzes.sql).
 */
const QUIZ_TYPES   = ['single', 'multiple', 'truefalse', 'short'];
const QUIZ_ID_RE   = '/^[A-Za-z0-9_-]{1,40}$/';

/** Quizzes of a course in module order, each with 'module' (0-based) and 'module_title'. */
function course_quizzes(array $course): array
{
    $out = [];
    foreach ($course['modules'] as $m => $module) {
        if (isset($module['quiz']) && is_array($module['quiz'])) {
            $out[] = $module['quiz'] + ['module' => $m, 'module_title' => $module['title']];
        }
    }
    return $out;
}

function quiz_find(array $course, ?string $id): ?array
{
    foreach (course_quizzes($course) as $quiz) {
        if ($quiz['id'] === $id) {
            return $quiz;
        }
    }
    return null;
}

function quiz_pass(array $quiz): float
{
    return (float) ($quiz['pass'] ?? 50);
}

function quiz_max_attempts(array $quiz): int
{
    return max(0, (int) ($quiz['attempts'] ?? 0));
}

/** Problems in a quiz of course.json (used by course_errors()). */
function quiz_errors(mixed $q, int $moduleNumber, array &$seenIds): array
{
    $err  = [];
    $p    = "modules[$moduleNumber].quiz";
    $text = fn($v) => (is_string($v) && $v !== '') || (is_array($v) && $v && array_filter($v, fn($s) => is_string($s) && $s !== '') === $v);
    if (!is_array($q)) {
        return ["$p: an object"];
    }
    $id = $q['id'] ?? null;
    if (!is_string($id) || !preg_match(QUIZ_ID_RE, $id)) {
        $err[] = "$p.id: A-Z, 0-9, _ and - (max 40)";
    } elseif (isset($seenIds[$id])) {
        $err[] = "quiz id $id is used twice";
    } else {
        $seenIds[$id] = true;
    }
    if (!$text($q['title'] ?? null)) $err[] = "$p.title: text";
    if (isset($q['pass']) && (!is_numeric($q['pass']) || $q['pass'] < 0 || $q['pass'] > 100)) $err[] = "$p.pass: 0 to 100";
    if (isset($q['attempts']) && (!is_int($q['attempts']) || $q['attempts'] < 0)) $err[] = "$p.attempts: 0 (unlimited) or more";
    $questions = $q['questions'] ?? null;
    if (!is_array($questions) || !$questions || !array_is_list($questions)) {
        return [...$err, "$p.questions: a non-empty list"];
    }
    $qids = [];
    foreach ($questions as $i => $question) {
        $qp   = "$p.questions[" . ($i + 1) . ']';
        $qid  = $question['id'] ?? null;
        $type = $question['type'] ?? null;
        if (!is_string($qid) || !preg_match(QUIZ_ID_RE, $qid) || isset($qids[$qid])) { $err[] = "$qp.id: unique, A-Z, 0-9, _ and -"; }
        $qids[(string) $qid] = true;
        if (!in_array($type, QUIZ_TYPES, true)) { $err[] = "$qp.type: " . implode(', ', QUIZ_TYPES); continue; }
        if (!$text($question['text'] ?? null)) $err[] = "$qp.text: text";
        $answer = $question['answer'] ?? null;
        if ($type === 'single' || $type === 'multiple') {
            $options = $question['options'] ?? null;
            if (!is_array($options) || count($options) < 2 || !array_is_list($options) || array_filter($options, fn($o) => !$text($o))) {
                $err[] = "$qp.options: at least 2 texts";
                continue;
            }
            $valid = fn($v) => is_int($v) && $v >= 0 && $v < count($options);
            if ($type === 'single' && !$valid($answer)) $err[] = "$qp.answer: the number of the right option (0 = first)";
            if ($type === 'multiple' && (!is_array($answer) || !$answer || array_filter($answer, fn($v) => !$valid($v)))) $err[] = "$qp.answer: list of right options (0 = first)";
        } elseif ($type === 'truefalse' && !is_bool($answer)) {
            $err[] = "$qp.answer: true or false";
        } elseif ($type === 'short' && (!is_array($answer) || !$answer || array_filter($answer, fn($v) => !is_string($v) || trim($v) === ''))) {
            $err[] = "$qp.answer: list of accepted answers";
        }
        if (isset($question['explain']) && !$text($question['explain'])) $err[] = "$qp.explain: text";
    }
    return $err;
}

/** The quiz as students may see it: no answers, no explanations. */
function quiz_public(array $quiz): array
{
    return array_map(fn($q) => array_intersect_key($q, array_flip(['id', 'type', 'text', 'options'])), $quiz['questions']);
}

/** Short answers are compared without case, accents, extra spaces or final punctuation. */
function quiz_normalize(string $s): string
{
    if (class_exists('Normalizer')) {
        $s = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($s, Normalizer::FORM_D)) ?? $s;
    }
    $s = mb_strtolower(trim($s));
    $s = preg_replace('/\s+/u', ' ', $s);
    return rtrim($s, " .!?;:");
}

/** The answer a student gave to one question, cleaned for its type (null = not answered). */
function quiz_clean_answer(array $question, mixed $given): mixed
{
    $count = count($question['options'] ?? []);
    return match ($question['type']) {
        'single'    => is_numeric($given) && (int) $given >= 0 && (int) $given < $count ? (int) $given : null,
        'multiple'  => is_array($given) ? array_values(array_unique(array_filter(array_map('intval', array_filter($given, 'is_numeric')), fn($v) => $v >= 0 && $v < $count))) : null,
        'truefalse' => in_array($given, ['1', '0', 1, 0, true, false], true) ? (bool) (int) $given : null,
        'short'     => is_string($given) && trim($given) !== '' ? mb_substr(trim($given), 0, 200) : null,
        default     => null,
    };
}

function quiz_is_correct(array $question, mixed $answer): bool
{
    if ($answer === null || $answer === []) {
        return false;
    }
    return match ($question['type']) {
        'single', 'truefalse' => $answer === $question['answer'],
        'multiple' => (function () use ($question, $answer) {
            $a = $answer; $b = $question['answer']; sort($a); sort($b);
            return $a === array_values(array_unique($b));
        })(),
        'short' => in_array(quiz_normalize($answer), array_map('quiz_normalize', $question['answer']), true),
        default => false,
    };
}

/**
 * Grades the posted answers (['q1' => '2', 'q2' => ['0', '3'], ...]).
 * Returns ['answers' => cleaned answers, 'correct' => [qid => bool], 'score' => 0..100, 'passed' => bool].
 */
function quiz_grade(array $quiz, array $posted): array
{
    $answers = [];
    $correct = [];
    foreach ($quiz['questions'] as $q) {
        $answers[$q['id']] = quiz_clean_answer($q, $posted[$q['id']] ?? null);
        $correct[$q['id']] = quiz_is_correct($q, $answers[$q['id']]);
    }
    $score = round(count(array_filter($correct)) / count($quiz['questions']) * 100, 1);
    return ['answers' => $answers, 'correct' => $correct, 'score' => $score, 'passed' => $score >= quiz_pass($quiz)];
}

/* =========================================================
   Attempts (MySQL)
   ========================================================= */

/** Summary per quiz for a student: [quiz_id => ['best' => %, 'passed' => bool, 'count' => n, 'last_id' => id]]. */
function quiz_results(int $userId, string $slug): array
{
    static $cache = [];
    if (isset($cache["$userId/$slug"])) {
        return $cache["$userId/$slug"];
    }
    $out = [];
    try {
        $stmt = db()?->prepare(
            'SELECT quiz_id, MAX(score) AS best, MAX(passed) AS passed, COUNT(*) AS n, MAX(id) AS last_id
               FROM quiz_attempts WHERE user_id = ? AND course_slug = ? GROUP BY quiz_id'
        );
        $stmt?->execute([$userId, $slug]);
        foreach ($stmt?->fetchAll() ?: [] as $r) {
            $out[$r['quiz_id']] = ['best' => (float) $r['best'], 'passed' => (bool) $r['passed'], 'count' => (int) $r['n'], 'last_id' => (int) $r['last_id']];
        }
    } catch (PDOException $e) {                        // table missing: run php database/install.php
        error_log('[quiz] ' . $e->getMessage());
    }
    return $cache["$userId/$slug"] = $out;
}

/** Attempts left for the signed-in user (null = unlimited). */
function quiz_attempts_left(array $quiz, array $result): ?int
{
    $max = quiz_max_attempts($quiz);
    return $max === 0 ? null : max(0, $max - ($result['count'] ?? 0));
}

/** Saves an attempt. Returns [attempt id, null] or [null, error key]. */
function quiz_submit(array $course, array $quiz, array $posted): array
{
    $user   = current_user();
    $result = quiz_results($user['id'], $course['slug'])[$quiz['id']] ?? [];
    if (quiz_attempts_left($quiz, $result) === 0) {
        return [null, 'quiz.err_no_attempts'];
    }
    $graded = quiz_grade($quiz, $posted);
    db()->prepare(
        'INSERT INTO quiz_attempts (user_id, course_slug, quiz_id, answers, correct, score, passed) VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $user['id'], $course['slug'], $quiz['id'],
        json_encode($graded['answers'], JSON_UNESCAPED_UNICODE), json_encode($graded['correct']),
        $graded['score'], (int) $graded['passed'],
    ]);
    $id = (int) db()->lastInsertId();
    activity_add($user['id'], $course['slug'], 0, 0);
    hook_emit('quiz.submitted', ['user_id' => $user['id'], 'course' => $course['slug'], 'quiz' => $quiz['id'],
        'score' => $graded['score'], 'passed' => $graded['passed']]);
    return [$id, null];
}

/** One attempt of the signed-in user (answers and correctness decoded), or null. */
function quiz_attempt(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM quiz_attempts WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, current_user()['id']]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['answers'] = json_decode($row['answers'], true) ?: [];
    $row['correct'] = json_decode($row['correct'], true) ?: [];
    return $row;
}

/** Best score of every enrolled student in every quiz: [user_id => [quiz_id => ['best', 'passed', 'count']]]. */
function quiz_gradebook(string $slug): array
{
    $out = [];
    try {
        $stmt = db()?->prepare(
            "SELECT a.user_id, a.quiz_id, MAX(a.score) AS best, MAX(a.passed) AS passed, COUNT(*) AS n
               FROM quiz_attempts a
               JOIN enrollments e ON e.user_id = a.user_id AND e.course_slug = a.course_slug AND e.status = 'active'
              WHERE a.course_slug = ? GROUP BY a.user_id, a.quiz_id"
        );
        $stmt?->execute([$slug]);
        foreach ($stmt?->fetchAll() ?: [] as $r) {
            $out[$r['user_id']][$r['quiz_id']] = ['best' => (float) $r['best'], 'passed' => (bool) $r['passed'], 'count' => (int) $r['n']];
        }
    } catch (PDOException) {
    }
    return $out;
}

/** Quizzes of the course the signed-in user has not passed yet (for the certificate). */
function quiz_pending(array $course): array
{
    $user = current_user();
    $res  = $user ? quiz_results($user['id'], $course['slug']) : [];
    return array_values(array_filter(course_quizzes($course), fn($q) => empty($res[$q['id']]['passed'])));
}

/** Minimum course grade for the certificate (course.json "certificate_grade"), or null when there is none. */
function quiz_certificate_grade(array $course): ?float
{
    $min = (float) ($course['certificate_grade'] ?? 0);
    return $min > 0 && course_quizzes($course) ? $min : null;
}

/** Course grade of a student: average of the best score in each quiz (a quiz not taken counts 0). Null without quizzes. */
function quiz_course_grade(array $course, int $userId, ?array $results = null): ?float
{
    $quizzes = course_quizzes($course);
    if (!$quizzes) {
        return null;
    }
    $results ??= quiz_results($userId, $course['slug']);
    $sum = 0.0;
    foreach ($quizzes as $q) {
        $sum += $results[$q['id']]['best'] ?? 0;
    }
    return round($sum / count($quizzes), 1);
}

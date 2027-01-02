<?php
/**
 * Course editor: turns the editor form into a course.json and back, saves safely, handles media uploads.
 * Used by pages/course-edit.php and tools/courses.php. Courses stay plain files (docs/COURSES.md).
 *
 * Safety rules:
 *   - the file is written only if it passes course_errors(), atomically (temp file + rename);
 *   - a save is refused if the file changed since the editor was opened (someone else saved);
 *   - the previous version is kept in storage/course-history/<slug>/ (last COURSE_HISTORY_KEEP);
 *   - lesson ids are generated and never edited, so students' progress is never lost by an edit.
 */
require_once __DIR__ . '/course.php';
require_once __DIR__ . '/images.php';

const COURSE_HISTORY_KEEP = 20;
const COURSE_MEDIA_MAX    = ['vtt' => 1_048_576, 'jpg' => 2_097_152, 'jpeg' => 2_097_152, 'png' => 2_097_152, 'webp' => 2_097_152,
                             'm4a' => 31_457_280, 'mp3' => 31_457_280];   // audio-only versions of the videos
const COURSE_COVER_MAX    = 8_388_608;                                  // 8 MB upload: phone photos fit, and are made smaller
const COURSE_COVER_WIDTH  = 1600;
const COURSE_MEDIA_RE     = '/^[a-z0-9_-]{1,64}\.(vtt|jpg|png|webp|m4a|mp3|mp4|webm)$/';   // files the editor may delete
const COURSE_VIDEO_TYPES  = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm'];
const VIDEO_PART_MAX_AGE  = 3 * 86400;                                  // unfinished uploads are deleted after 3 days

/** Encodes a course the way the repository keeps them (2-space indent, readable accents). */
function course_json(array $course): string
{
    foreach (array_keys($course) as $key) {
        if (str_starts_with((string) $key, '_')) {
            unset($course[$key]);                         // internal fields (_dir, _errors)
        }
    }
    $json = json_encode($course, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    return preg_replace_callback('/^( +)/m', fn($m) => str_repeat(' ', intdiv(strlen($m[1]), 2)), $json) . "\n";
}

/** Fingerprint of the course file on disk: the editor sends it back to detect concurrent saves. */
function course_revision(string $slug): string
{
    $file = courses_dir() . "/$slug/course.json";
    return is_file($file) ? sha1_file($file) : '';
}

/** Creates courses/<slug>/ as a draft. Returns problems (empty = created). */
function course_create(string $slug, array $title): array
{
    if (!preg_match(COURSE_SLUG_RE, $slug)) {
        return ['editor.err_slug'];
    }
    $dir = courses_dir() . "/$slug";
    if (file_exists($dir)) {
        return ['editor.err_slug_taken'];
    }
    if (!is_writable(courses_dir())) {
        return ['editor.err_not_writable'];
    }
    $title  = array_filter(array_map('trim', $title), 'strlen') ?: ['pt' => $slug];
    $course = [
        '$schema'    => '../course.schema.json',
        'slug'       => $slug,
        'title'      => $title,
        'instructor' => function_exists('current_user') ? (current_user()['name'] ?? '') : '',
        'level'      => 'beginner',
        'language'   => config('app')['default_lang'],
        'license'    => 'CC-BY-SA-4.0',
        'status'     => 'draft',
        'enrollment' => 'open',
        'videos'     => ['video-1' => ['src' => 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4', 'type' => 'video/mp4', 'duration' => '0:05']],
        'modules'    => [[
            'title'   => ['pt' => 'Módulo 1', 'en' => 'Module 1'],
            'hours'   => 1,
            'lessons' => [['id' => '1-1', 'title' => ['pt' => 'Boas-vindas', 'en' => 'Welcome'], 'video' => 'video-1']],
        ]],
    ];
    mkdir("$dir/media", 0775, true);
    file_put_contents("$dir/course.json", course_json($course));
    return [];
}

/**
 * New course copied from another one: same modules, lessons, quizzes, videos and media files,
 * as a draft with the new slug and title. Students, progress and certificates are not copied.
 * Returns a list of error keys (empty = created).
 */
function course_duplicate(string $from, string $slug, array $title): array
{
    $src = courses_dir() . "/$from";
    $original = is_file("$src/course.json") ? json_decode((string) file_get_contents("$src/course.json"), true) : null;
    if (!preg_match(COURSE_SLUG_RE, $from) || !is_array($original)) {
        return ['editor.err_copy_source'];
    }
    if (!preg_match(COURSE_SLUG_RE, $slug)) {
        return ['editor.err_slug'];
    }
    $dir = courses_dir() . "/$slug";
    if (file_exists($dir)) {
        return ['editor.err_slug_taken'];
    }
    if (!is_writable(courses_dir())) {
        return ['editor.err_not_writable'];
    }
    $course           = $original;
    $course['slug']   = $slug;
    $course['status'] = 'draft';
    $title = array_filter(array_map('trim', $title), 'strlen');
    $course['title'] = $title ?: (is_array($original['title'])
        ? array_map(fn($v) => $v . ' (' . t('editor.copy_suffix') . ')', $original['title'])
        : $original['title'] . ' (' . t('editor.copy_suffix') . ')');
    if (function_exists('current_user') && ($me = current_user()['name'] ?? '')) {
        $course['instructor'] = $course['instructor'] ?? $me;
    }
    mkdir("$dir/media", 0775, true);
    foreach (glob("$src/media/*") ?: [] as $file) {
        if (is_file($file)) {
            $to = "$dir/media/" . basename($file);
            // Videos can be very large and are never overwritten: both courses share the same file on disk when possible.
            (preg_match('/\.(mp4|webm)$/i', $file) && @link($file, $to)) || copy($file, $to);
        }
    }
    file_put_contents("$dir/course.json", course_json($course));
    return [];
}

/**
 * Saves a course edited in the interface.
 * Returns ['ok' => true] or ['ok' => false, 'errors' => [...]] (translation keys or validator messages).
 */
function course_save(array $course, string $revision): array
{
    $slug = $course['slug'];
    $dir  = courses_dir() . "/$slug";
    $file = "$dir/course.json";
    if (!is_file($file)) {
        return ['ok' => false, 'errors' => ['editor.err_missing']];
    }
    if (!hash_equals(course_revision($slug), $revision)) {
        return ['ok' => false, 'errors' => ['editor.err_conflict']];
    }
    if ($errors = course_errors($course, $slug)) {
        return ['ok' => false, 'errors' => $errors];
    }
    if (!is_writable($file) || !is_writable($dir)) {
        return ['ok' => false, 'errors' => ['editor.err_not_writable']];
    }

    // Keep the previous version.
    $history = APP_ROOT . "/storage/course-history/$slug";
    if (!is_dir($history)) {
        mkdir($history, 0775, true);
    }
    copy($file, $history . '/' . date('Ymd-His') . '-' . substr(course_revision($slug), 0, 8) . '.json');
    $old = glob("$history/*.json") ?: [];
    sort($old);
    foreach (array_slice($old, 0, max(0, count($old) - COURSE_HISTORY_KEEP)) as $f) {
        unlink($f);
    }

    $tmp = "$file.tmp-" . bin2hex(random_bytes(4));
    file_put_contents($tmp, course_json($course));
    if (!rename($tmp, $file)) {
        @unlink($tmp);
        return ['ok' => false, 'errors' => ['editor.err_not_writable']];
    }
    function_exists('hook_emit') && hook_emit('course.saved', ['course' => $slug, 'user_id' => current_user()['id'] ?? null]);
    return ['ok' => true];
}

/* =========================================================
   Form ⇄ course
   ========================================================= */

/** Text field from the form: {"pt": "...", "en": "..."} without empty languages ('' when all are empty). */
function editor_text(mixed $value): string|array
{
    if (!is_array($value)) {
        return trim((string) $value);
    }
    $langs = array_keys(config('app')['languages']);
    $out   = [];
    foreach ($langs as $lang) {
        $v = trim((string) ($value[$lang] ?? ''));
        if ($v !== '') {
            $out[$lang] = $v;
        }
    }
    return $out ?: '';
}

/** Value of a text for one language in the form (a plain string shows in the course's main language). */
function editor_text_value(mixed $value, string $lang, string $mainLang): string
{
    if (is_array($value)) {
        return (string) ($value[$lang] ?? '');
    }
    return $lang === $mainLang ? (string) $value : '';
}

/**
 * Builds the course from the posted form, on top of the saved course (fields the editor does not know are kept).
 */
function editor_from_post(array $post, array $saved): array
{
    $c = $saved;
    unset($c['_dir'], $c['_errors']);
    $c['title'] = editor_text($post['title'] ?? []);
    foreach (['lead' => 'text', 'instructor' => 'plain', 'level' => 'plain', 'language' => 'plain',
              'license' => 'plain', 'enrollment' => 'plain', 'starts' => 'plain', 'ends' => 'plain', 'cover' => 'plain'] as $field => $kind) {
        $v = $kind === 'text' ? editor_text($post[$field] ?? []) : trim((string) ($post[$field] ?? ''));
        if ($v === '' || $v === []) {
            unset($c[$field]);
        } else {
            $c[$field] = $v;
        }
    }
    $c['status'] = ($post['status'] ?? '') === 'published' ? 'published' : 'draft';
    if (isset($post['certificate'])) {
        $c['certificate'] = $post['certificate'] === '1';
    }
    $grade = trim((string) ($post['certificate_grade'] ?? ''));
    if ($grade === '' || $grade === '0') {
        unset($c['certificate_grade']);
    } else {
        $c['certificate_grade'] = is_numeric($grade) ? $grade + 0 : $grade;
    }
    $tags = array_values(array_filter(array_map('trim', explode(',', (string) ($post['tags'] ?? ''))), 'strlen'));
    if ($tags) {
        $c['tags'] = $tags;
    } else {
        unset($c['tags']);
    }

    $c['videos'] = [];
    foreach ((array) ($post['videos'] ?? []) as $v) {
        $key = (string) ($v['key'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_-]{1,40}$/', $key)) {
            continue;
        }
        $video = (array) ($saved['videos'][$key] ?? []);              // keeps fields the editor does not show
        $video['src'] = trim((string) ($v['src'] ?? ''));
        if ($yt = youtube_id($video['src'])) {                        // one form for every kind of YouTube link
            $video['src'] = "https://www.youtube.com/watch?v=$yt";
            $v['type']    = '';
        }
        foreach (['type', 'duration', 'poster', 'audio', 'credit', 'credit_url'] as $f) {
            $val = trim((string) ($v[$f] ?? ''));
            if ($val !== '') {
                $video[$f] = $val;
            } else {
                unset($video[$f]);
            }
        }
        unset($video['captions']);
        $langs    = array_keys(config('app')['languages']);
        $other    = array_diff_key((array) ($saved['videos'][$key]['captions'] ?? []), array_flip($langs));
        $captions = $other + array_filter(array_map('trim', (array) ($v['captions'] ?? [])), 'strlen');
        if ($captions) {
            $video['captions'] = $captions;
        }
        $c['videos'][$key] = $video;
    }

    $oldLessons = [];
    $oldQuizzes = [];
    foreach ((array) ($saved['modules'] ?? []) as $m) {
        foreach ((array) ($m['lessons'] ?? []) as $l) {
            $oldLessons[$l['id'] ?? ''] = $l;
        }
        if (isset($m['quiz']['id'])) {
            $oldQuizzes[$m['quiz']['id']] = $m['quiz'];
        }
    }
    $langs    = config('app')['languages'];
    $mainLang = isset($langs[$c['language'] ?? '']) ? $c['language'] : config('app')['default_lang'];
    $c['modules'] = [];
    foreach (array_values((array) ($post['modules'] ?? [])) as $m) {
        $module = ['title' => editor_text($m['title'] ?? [])];
        if (($m['hours'] ?? '') !== '') {
            $module['hours'] = is_numeric($m['hours']) ? $m['hours'] + 0 : $m['hours'];
        }
        $module['lessons'] = [];
        foreach (array_values((array) ($m['lessons'] ?? [])) as $l) {
            $id = (string) ($l['id'] ?? '');
            $module['lessons'][] = array_merge($oldLessons[$id] ?? [], [
                'id'    => $id,
                'title' => editor_text($l['title'] ?? []),
                'video' => (string) ($l['video'] ?? ''),
            ]);
        }
        if (isset($m['quiz']) && is_array($m['quiz'])) {
            $module['quiz'] = editor_quiz_from_post($m['quiz'], $oldQuizzes, $mainLang);
        }
        $c['modules'][] = $module;
    }
    return $c;
}

/** Lines of a textarea, trimmed, without empty ones. */
function editor_lines(mixed $text): array
{
    return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $text)), 'strlen'));
}

/**
 * A module quiz from the form. Options are typed one per line, one box per language; in the course's main
 * language a line that starts with * marks a right answer. Fields the editor does not show are kept.
 */
function editor_quiz_from_post(array $p, array $oldQuizzes, string $mainLang): array
{
    $langs = array_keys(config('app')['languages']);
    $id    = (string) ($p['id'] ?? '');
    $quiz  = $oldQuizzes[$id] ?? [];
    $quiz['id']    = $id;
    $quiz['title'] = editor_text($p['title'] ?? []);
    foreach (['pass', 'attempts'] as $f) {
        $v = trim((string) ($p[$f] ?? ''));
        if ($v === '') {
            unset($quiz[$f]);
        } else {
            $quiz[$f] = ctype_digit($v) ? (int) $v : (is_numeric($v) ? $v + 0 : $v);
        }
    }
    $oldQuestions = [];
    foreach ((array) ($quiz['questions'] ?? []) as $q) {
        $oldQuestions[$q['id'] ?? ''] = $q;
    }
    $quiz['questions'] = [];
    foreach (array_values((array) ($p['questions'] ?? [])) as $q) {
        $qid  = (string) ($q['id'] ?? '');
        $type = in_array($q['type'] ?? '', QUIZ_TYPES, true) ? $q['type'] : 'single';
        $question = array_merge($oldQuestions[$qid] ?? [], ['id' => $qid, 'type' => $type, 'text' => editor_text($q['text'] ?? [])]);
        unset($question['options'], $question['answer']);

        if ($type === 'single' || $type === 'multiple') {
            $lines = [];
            foreach ($langs as $lang) {
                $lines[$lang] = editor_lines($q['options'][$lang] ?? '');
            }
            $marksFrom = $lines[$mainLang] ? $mainLang : (array_key_first(array_filter($lines)) ?? $mainLang);
            $right     = [];
            foreach ($lines[$marksFrom] as $i => $line) {
                if (str_starts_with($line, '*')) {
                    $right[] = $i;
                }
            }
            $options = [];
            foreach ($lines[$marksFrom] as $i => $_) {
                $byLang = [];
                foreach ($langs as $lang) {
                    if (isset($lines[$lang][$i])) {
                        $byLang[$lang] = ltrim(ltrim($lines[$lang][$i], '*'));
                    }
                }
                $byLang    = array_filter($byLang, 'strlen');
                $options[] = count($byLang) === 1 && isset($byLang[$mainLang]) ? $byLang[$mainLang] : $byLang;
            }
            $question['options'] = $options;
            if ($type === 'single' && $right) {
                $question['answer'] = $right[0];
            } elseif ($type === 'multiple' && $right) {
                $question['answer'] = $right;
            }
        } elseif ($type === 'truefalse') {
            $question['answer'] = ($q['answer_tf'] ?? '1') === '1';
        } else {
            $question['answer'] = editor_lines($q['answer_short'] ?? '');
        }

        $explain = editor_text($q['explain'] ?? []);
        if ($explain === '') {
            unset($question['explain']);
        } else {
            $question['explain'] = $explain;
        }
        $quiz['questions'][] = $question;
    }
    return $quiz;
}

/** Options of a question as typed in the editor: one line each, "* " before the right ones (main language only). */
function editor_quiz_options_text(array $question, string $lang, string $mainLang): string
{
    $right = (array) ($question['answer'] ?? []);
    $lines = [];
    foreach ((array) ($question['options'] ?? []) as $i => $opt) {
        $text = editor_text_value($opt, $lang, $mainLang);
        if ($lang === $mainLang && in_array($i, $right, true)) {
            $text = '* ' . $text;
        }
        $lines[] = $text;
    }
    return rtrim(implode("\n", $lines));
}

/** A quiz id not used yet in the course, like "m2-quiz". */
function editor_new_quiz_id(array $course, int $module): string
{
    $used = array_column(course_quizzes($course), 'id');
    $id   = 'm' . ($module + 1) . '-quiz';
    for ($n = 2; in_array($id, $used, true); $n++) {
        $id = 'm' . ($module + 1) . "-quiz-$n";
    }
    return $id;
}

/** A new, empty question for a quiz. */
function editor_new_question(array $quiz): array
{
    $used = array_column((array) ($quiz['questions'] ?? []), 'id');
    $n    = count($used) + 1;
    while (in_array("q$n", $used, true)) {
        $n++;
    }
    return ['id' => "q$n", 'type' => 'single', 'text' => '', 'options' => ['', ''], 'answer' => 0];
}

/** How many attempts each quiz of a course has (for warnings in the editor). */
function editor_quiz_attempts(string $slug): array
{
    try {
        $stmt = db()?->prepare('SELECT quiz_id, COUNT(*) FROM quiz_attempts WHERE course_slug = ? GROUP BY quiz_id');
        $stmt?->execute([$slug]);
        return array_map('intval', $stmt?->fetchAll(PDO::FETCH_KEY_PAIR) ?: []);
    } catch (PDOException) {
        return [];
    }
}

/** A lesson id not used yet in the course, like "3-4". */
function editor_new_lesson_id(array $course, int $module): string
{
    $used = [];
    foreach ($course['modules'] as $m) {
        foreach ($m['lessons'] as $l) {
            $used[$l['id']] = true;
        }
    }
    $n = count($course['modules'][$module]['lessons'] ?? []) + 1;
    while (isset($used[($module + 1) . "-$n"])) {
        $n++;
    }
    return ($module + 1) . "-$n";
}

/**
 * Structural edits (add / remove / move) on the unsaved course. The action comes from the button pressed:
 * add_video, del_video:<key>, add_module, del_module:<m>, up_module:<m>, down_module:<m>,
 * add_lesson:<m>, del_lesson:<m>:<l>, up_lesson:<m>:<l>, down_lesson:<m>:<l>,
 * add_quiz:<m>, del_quiz:<m>, add_question:<m>, del_question:<m>:<q>, up_question:<m>:<q>, down_question:<m>:<q>
 * Returns the changed course, or null for an unknown action.
 */
function editor_apply_action(array $c, string $action): ?array
{
    $parts = explode(':', $action);
    $name  = $parts[0];
    $m     = isset($parts[1]) ? (int) $parts[1] : null;
    $l     = isset($parts[2]) ? (int) $parts[2] : null;
    $mods  = &$c['modules'];
    $firstVideo = array_key_first($c['videos']) ?? '';

    switch ($name) {
        case 'add_video':
            $n = count($c['videos']) + 1;
            while (isset($c['videos']["video-$n"])) $n++;
            $c['videos']["video-$n"] = ['src' => '', 'type' => 'video/mp4', 'duration' => '0:00'];
            return $c;
        case 'del_video':                                                   // only when no lesson uses it
            $key = $parts[1] ?? '';
            if ((editor_video_uses($c)[$key] ?? 0) === 0) unset($c['videos'][$key]);
            return $c;
        case 'add_module':
            $mods[] = ['title' => '', 'hours' => 1, 'lessons' => []];
            $i = count($mods) - 1;
            $mods[$i]['lessons'][] = ['id' => editor_new_lesson_id($c, $i), 'title' => '', 'video' => $firstVideo];
            return $c;
        case 'del_module':
            if (isset($mods[$m]) && count($mods) > 1) array_splice($mods, $m, 1);
            return $c;
        case 'up_module':
        case 'down_module':
            $to = $name === 'up_module' ? $m - 1 : $m + 1;
            if (isset($mods[$m], $mods[$to])) [$mods[$m], $mods[$to]] = [$mods[$to], $mods[$m]];
            return $c;
        case 'add_lesson':
            if (isset($mods[$m])) $mods[$m]['lessons'][] = ['id' => editor_new_lesson_id($c, $m), 'title' => '', 'video' => $firstVideo];
            return $c;
        case 'del_lesson':
            if (isset($mods[$m]['lessons'][$l])) array_splice($mods[$m]['lessons'], $l, 1);
            return $c;
        case 'add_quiz':
            if (isset($mods[$m]) && !isset($mods[$m]['quiz'])) {
                $quiz = ['id' => editor_new_quiz_id($c, $m), 'title' => t('quiz.default_title', ['n' => $m + 1]), 'pass' => 50, 'attempts' => 0, 'questions' => []];
                $quiz['questions'][] = editor_new_question($quiz);
                $mods[$m]['quiz'] = $quiz;
            }
            return $c;
        case 'del_quiz':
            unset($mods[$m]['quiz']);
            return $c;
        case 'add_question':
            if (isset($mods[$m]['quiz'])) $mods[$m]['quiz']['questions'][] = editor_new_question($mods[$m]['quiz']);
            return $c;
        case 'del_question':
            if (isset($mods[$m]['quiz']['questions'][$l]) && count($mods[$m]['quiz']['questions']) > 1) array_splice($mods[$m]['quiz']['questions'], $l, 1);
            return $c;
        case 'up_question':
        case 'down_question':
            if (!isset($mods[$m]['quiz']['questions'])) return $c;
            $qs = &$mods[$m]['quiz']['questions'];
            $to = $name === 'up_question' ? $l - 1 : $l + 1;
            if (isset($qs[$l], $qs[$to])) [$qs[$l], $qs[$to]] = [$qs[$to], $qs[$l]];
            return $c;
        case 'up_lesson':
        case 'down_lesson':
            if (!isset($mods[$m]['lessons'][$l])) return $c;
            $lessons = &$mods[$m]['lessons'];
            $to = $name === 'up_lesson' ? $l - 1 : $l + 1;
            if (isset($lessons[$to])) {
                [$lessons[$l], $lessons[$to]] = [$lessons[$to], $lessons[$l]];
            } elseif ($name === 'up_lesson' && isset($mods[$m - 1])) {       // first lesson → end of previous module
                $mods[$m - 1]['lessons'][] = array_splice($lessons, $l, 1)[0];
            } elseif ($name === 'down_lesson' && isset($mods[$m + 1])) {     // last lesson → start of next module
                array_unshift($mods[$m + 1]['lessons'], array_splice($lessons, $l, 1)[0]);
            }
            return $c;
    }
    return null;
}

/** How many lessons use each video key. */
function editor_video_uses(array $course): array
{
    $uses = array_fill_keys(array_keys($course['videos'] ?? []), 0);
    foreach ($course['modules'] ?? [] as $m) {
        foreach ($m['lessons'] ?? [] as $l) {
            $uses[$l['video'] ?? ''] = ($uses[$l['video'] ?? ''] ?? 0) + 1;
        }
    }
    return $uses;
}

/* =========================================================
   Media (captions and images) and activity
   ========================================================= */

/** Files in courses/<slug>/media/: name => size in bytes. */
function editor_media_list(string $slug): array
{
    $files = [];
    foreach (glob(courses_dir() . "/$slug/media/*") ?: [] as $f) {
        if (is_file($f)) {
            $files[basename($f)] = filesize($f);
        }
    }
    ksort($files);
    return $files;
}

/** File name without extension, safe for media/: lowercase letters, digits, - and _ (accents removed). */
function editor_safe_name(string $original): string
{
    $base = pathinfo($original, PATHINFO_FILENAME);
    if (class_exists('Normalizer')) {
        $base = preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($base, Normalizer::FORM_D) ?: $base) ?? $base;   // "Inglês" → "Ingles"
    }
    $base = strtolower(preg_replace('/[^A-Za-z0-9_-]+/', '-', $base));
    return substr(trim($base, '-') ?: 'file', 0, 60);
}

/** Saves an uploaded caption or image in the course's media folder. Returns [file name, null] or [null, error key]. */
function editor_upload(string $slug, array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'editor.err_upload'];
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!isset(COURSE_MEDIA_MAX[$ext])) {
        return [null, 'editor.err_upload_type'];
    }
    if ($file['size'] > COURSE_MEDIA_MAX[$ext]) {
        return [null, 'editor.err_upload_size'];
    }
    if ($ext === 'vtt') {
        if (!str_starts_with(ltrim((string) file_get_contents($file['tmp_name'], false, null, 0, 16), "\xEF\xBB\xBF"), 'WEBVTT')) {
            return [null, 'editor.err_upload_vtt'];
        }
    } elseif ($ext === 'm4a' || $ext === 'mp3') {
        $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 12);
        $ok   = $ext === 'm4a' ? substr($head, 4, 4) === 'ftyp'
                               : (str_starts_with($head, 'ID3') || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0));
        if (!$ok) {
            return [null, 'editor.err_upload_type'];
        }
    } elseif (!@getimagesize($file['tmp_name'])) {
        return [null, 'editor.err_upload_type'];
    }
    $name = editor_safe_name((string) $file['name']) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
    $dir  = courses_dir() . "/$slug/media";
    if (!is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    if (!is_writable($dir) || !move_uploaded_file($file['tmp_name'], "$dir/$name")) {
        return [null, 'editor.err_not_writable'];
    }
    return [$name, null];
}

/** Largest cover this server accepts, in bytes. */
function cover_max_bytes(): int
{
    return min(COURSE_COVER_MAX, ...array_filter(array_map(
        fn($key) => (int) (ini_parse_quantity((string) ini_get($key)) * .9), ['upload_max_filesize', 'post_max_size'])));
}

/**
 * Saves an uploaded cover as a light WebP in the course's media folder. Returns [file name, null] or [null, error key].
 * The name comes from the content: a new cover never shows an old copy from the browser's cache.
 */
function editor_cover_upload(string $slug, array $file): array
{
    $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error === UPLOAD_ERR_INI_SIZE || ($file['size'] ?? 0) > COURSE_COVER_MAX) {
        return [null, 'editor.err_cover_size'];
    }
    if ($error !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return [null, 'editor.err_upload'];
    }
    [$src, $problem] = image_open($file['tmp_name']);
    if (!$src) {
        return [null, $problem === 'gd' ? 'avatar.err_gd' : 'editor.err_cover_type'];
    }
    [$w, $h] = [imagesx($src), imagesy($src)];
    $width   = min($w, COURSE_COVER_WIDTH);
    $height  = max(1, (int) round($h * $width / $w));
    $dst     = imagecreatetruecolor($width, $height);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));      // transparent PNGs on white
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $width, $height, $w, $h);

    $dir = courses_dir() . "/$slug/media";
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $tmp = "$dir/cover.tmp-" . bin2hex(random_bytes(4));
    if (!is_writable($dir) || !imagewebp($dst, $tmp, 82)) {
        @unlink($tmp);
        return [null, 'editor.err_not_writable'];
    }
    $name = 'capa-' . substr(sha1_file($tmp), 0, 10) . '.webp';
    if (!rename($tmp, "$dir/$name")) {
        @unlink($tmp);
        return [null, 'editor.err_not_writable'];
    }
    return [$name, null];
}

function editor_media_delete(string $slug, string $name): bool
{
    if (!preg_match(COURSE_MEDIA_RE, $name)) {
        return false;
    }
    $file = courses_dir() . "/$slug/media/$name";
    return is_file($file) && unlink($file);
}

/** True when the course shows or plays this media file: it must not be deleted. */
function editor_media_in_use(array $course, string $name): bool
{
    if (($course['cover'] ?? null) === "media/$name") {
        return true;
    }
    foreach ($course['videos'] ?? [] as $v) {
        if (in_array("media/$name", [$v['src'] ?? null, $v['audio'] ?? null], true)) {
            return true;
        }
    }
    return false;
}

/* ---------- Video uploads in pieces (api/video-upload.php, assets/js/video-upload.js) ----------
   A video is sent in small pieces, so it works on hosting with a small upload limit, and continues where it
   stopped when the connection drops. The pieces are joined in storage/video-uploads/ and the file only
   reaches the course folder when it is complete. */

/** Largest piece the browser may send: 2 MB, or less when PHP accepts less. */
function video_piece_max(): int
{
    $limits = [2_097_152];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $bytes = ini_parse_quantity((string) ini_get($key));
        if ($bytes > 0) {
            $limits[] = (int) ($bytes * .9);                            // room for the other form fields
        }
    }
    return max(65_536, min($limits));
}

/**
 * Checks a video before it is sent and finds its unfinished copy.
 * Returns [['part' => path, 'ext' => ..., 'size' => bytes, 'offset' => bytes already here], null] or [null, error key].
 */
function video_upload_open(int $userId, string $slug, string $name, int $size, string $modified): array
{
    $max = (int) (config('app')['video_max_mb'] ?? 0) * 1_048_576;
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!isset(COURSE_VIDEO_TYPES[$ext])) {
        return [null, 'editor.err_video_type'];
    }
    if ($size < 1 || $size > $max) {
        return [null, 'editor.err_video_size'];
    }
    $dir = APP_ROOT . '/storage/video-uploads';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return [null, 'editor.err_not_writable'];
    }
    foreach (glob("$dir/*.part") ?: [] as $old) {
        if ((int) @filemtime($old) < time() - VIDEO_PART_MAX_AGE) {
            @unlink($old);
        }
    }
    // The same person choosing the same file again continues the same upload.
    $part   = $dir . '/' . hash('sha256', implode('|', [$userId, $slug, $name, $size, $modified])) . '.part';
    $offset = is_file($part) ? (int) filesize($part) : 0;
    $free   = @disk_free_space($dir);
    if ($free !== false && $free < $size - $offset + 52_428_800) {       // always leave 50 MB free
        return [null, 'editor.err_video_space'];
    }
    return [['part' => $part, 'ext' => $ext === 'm4v' ? 'mp4' : $ext, 'size' => $size, 'offset' => $offset], null];
}

/** Adds a piece. Returns [new offset, null], or [current offset, error key] ('offset' = not the piece expected). */
function video_upload_append(array $up, int $offset, string $pieceFile): array
{
    $out = @fopen($up['part'], 'c+b');
    if (!$out) {
        return [$up['offset'], 'editor.err_not_writable'];
    }
    flock($out, LOCK_EX);
    $have  = (int) fstat($out)['size'];
    $piece = (int) filesize($pieceFile);
    $error = null;
    if ($offset !== $have) {
        $error = 'offset';                                              // e.g. the answer to the last piece was lost
    } elseif ($piece < 1 || $have + $piece > $up['size']) {
        $error = 'editor.err_upload';
    } elseif ($have === 0 && !video_signature_ok($pieceFile, $up['ext'])) {
        $error = 'editor.err_video_type';                               // found out at the first piece, not after 500 MB
    } else {
        $in = fopen($pieceFile, 'rb');
        fseek($out, $have);
        if (stream_copy_to_stream($in, $out) !== $piece || !fflush($out)) {
            ftruncate($out, $have);
            $error = 'editor.err_not_writable';
        } else {
            $have += $piece;
        }
        fclose($in);
    }
    flock($out, LOCK_UN);
    fclose($out);
    return [$have, $error];
}

/** The first bytes of an MP4 ("ftyp") or WebM (EBML) file. */
function video_signature_ok(string $file, string $ext): bool
{
    $head = (string) file_get_contents($file, false, null, 0, 12);
    return $ext === 'webm' ? str_starts_with($head, "\x1A\x45\xDF\xA3") : substr($head, 4, 4) === 'ftyp';
}

/** Moves a complete video to the course's media folder, never over another file. Returns [file name, null] or [null, error key]. */
function video_upload_finish(array $up, string $slug, string $original): array
{
    $dir = courses_dir() . "/$slug/media";
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $base = editor_safe_name($original);
    $name = "$base.{$up['ext']}";
    for ($n = 2; file_exists("$dir/$name"); $n++) {
        $name = "$base-$n.{$up['ext']}";
    }
    if (!is_writable($dir) || !@rename($up['part'], "$dir/$name")) {
        return [null, 'editor.err_not_writable'];
    }
    @chmod("$dir/$name", 0664);
    return [$name, null];
}

/** How many students have started each lesson (shown before deleting a lesson). */
function editor_lesson_activity(string $slug): array
{
    try {
        $stmt = db()->prepare('SELECT lesson_id, COUNT(*) FROM lesson_progress WHERE course_slug = ? GROUP BY lesson_id');
        $stmt->execute([$slug]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    } catch (Throwable) {
        return [];
    }
}

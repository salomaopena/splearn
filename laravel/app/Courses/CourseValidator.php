<?php

namespace App\Courses;

/** Checks a course.json (docs/COURSES.md). Same rules as includes/course.php and includes/quiz.php. */
class CourseValidator
{
    public const ENROLLMENT_MODES = ['open', 'approval', 'closed'];

    private const SLUG_RE = '/^[a-z0-9][a-z0-9-]{1,59}$/';

    private const LESSON_RE = '/^[A-Za-z0-9_-]{1,50}$/';

    private const LEVELS = ['beginner', 'intermediate', 'advanced'];

    private const QUIZ_TYPES = ['single', 'multiple', 'truefalse', 'short'];

    private const QUIZ_ID_RE = '/^[A-Za-z0-9_-]{1,40}$/';

    /** @return list<string> problems (empty = valid) */
    public static function errors(mixed $c, string $folder): array
    {
        if (! is_array($c)) {
            return ['course.json is not valid JSON'];
        }
        $err = [];
        $text = fn ($v) => (is_string($v) && $v !== '') || (is_array($v) && $v && array_filter($v, fn ($s) => is_string($s) && $s !== '') === $v);
        $path = fn ($v) => is_string($v) && (preg_match('#^https?://#', $v) || (preg_match('#^[A-Za-z0-9_\-][A-Za-z0-9_\-/.]*$#', $v) && ! str_contains($v, '..')));

        if (($c['slug'] ?? null) !== $folder || ! preg_match(self::SLUG_RE, $folder)) {
            $err[] = "slug must match the folder name and use a-z, 0-9 and - ($folder)";
        }
        if (! $text($c['title'] ?? null)) {
            $err[] = 'title: text or {"pt": "...", "en": "..."}';
        }
        if (isset($c['lead']) && ! $text($c['lead'])) {
            $err[] = 'lead: text or {"pt": "...", "en": "..."}';
        }
        if (! in_array($c['status'] ?? null, ['published', 'draft'], true)) {
            $err[] = 'status: "published" or "draft"';
        }
        if (isset($c['level']) && ! in_array($c['level'], self::LEVELS, true)) {
            $err[] = 'level: '.implode(', ', self::LEVELS);
        }
        if (isset($c['certificate']) && ! is_bool($c['certificate'])) {
            $err[] = 'certificate: true or false';
        }
        if (isset($c['certificate_grade']) && (! is_numeric($c['certificate_grade']) || $c['certificate_grade'] < 0 || $c['certificate_grade'] > 100)) {
            $err[] = 'certificate_grade: 0 to 100';
        }
        if (isset($c['enrollment']) && ! in_array($c['enrollment'], self::ENROLLMENT_MODES, true)) {
            $err[] = 'enrollment: '.implode(', ', self::ENROLLMENT_MODES);
        }
        if (isset($c['tags']) && (! is_array($c['tags']) || array_filter($c['tags'], 'is_string') !== $c['tags'])) {
            $err[] = 'tags: a list of texts';
        }
        foreach (['starts', 'ends'] as $d) {
            if (isset($c[$d]) && (! is_string($c[$d]) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $c[$d]) || ! strtotime($c[$d]))) {
                $err[] = "$d: YYYY-MM-DD";
            }
        }
        if (isset($c['cover']) && ! $path($c['cover'])) {
            $err[] = 'cover: a URL or a path inside the course folder';
        }

        $videos = is_array($c['videos'] ?? null) ? $c['videos'] : [];
        if (! $videos) {
            $err[] = 'videos: at least one video';
        }
        foreach ($videos as $vid => $v) {
            if (! $path($v['src'] ?? null)) {
                $err[] = "videos.$vid.src: a URL or a path inside the course folder";
            } elseif (preg_match('~^https?://([a-z-]+\.)*(youtube(-nocookie)?\.com|youtu\.be)(/|$)~i', $v['src']) && ! self::youtubeId($v['src'])) {
                $err[] = "videos.$vid.src: not the address of a YouTube video (playlists and channels are not accepted)";
            }
            if (isset($v['duration']) && ! preg_match('/^(\d+:)?\d{1,2}:\d{2}$/', (string) $v['duration'])) {
                $err[] = "videos.$vid.duration: m:ss or h:mm:ss";
            }
            if (isset($v['poster']) && ! $path($v['poster'])) {
                $err[] = "videos.$vid.poster: a URL or a path";
            }
            if (isset($v['audio']) && ! $path($v['audio'])) {
                $err[] = "videos.$vid.audio: a URL or a path";
            }
            foreach ((array) ($v['captions'] ?? []) as $lang => $file) {
                if (! $path($file)) {
                    $err[] = "videos.$vid.captions.$lang: a URL or a path";
                }
            }
        }

        $modules = $c['modules'] ?? null;
        if (! is_array($modules) || ! $modules || ! array_is_list($modules)) {
            $err[] = 'modules: a non-empty list';

            return $err;
        }
        $seen = [];
        $quizIds = [];
        foreach ($modules as $i => $m) {
            $n = $i + 1;
            if (isset($m['quiz'])) {
                array_push($err, ...self::quizErrors($m['quiz'], $n, $quizIds));
            }
            if (! $text($m['title'] ?? null)) {
                $err[] = "modules[$n].title: text";
            }
            if (isset($m['hours']) && (! is_numeric($m['hours']) || $m['hours'] < 0)) {
                $err[] = "modules[$n].hours: a number";
            }
            if (! is_array($m['lessons'] ?? null) || ! $m['lessons']) {
                $err[] = "modules[$n].lessons: a non-empty list";

                continue;
            }
            foreach ($m['lessons'] as $l) {
                $id = $l['id'] ?? null;
                if (! is_string($id) || ! preg_match(self::LESSON_RE, $id)) {
                    $err[] = "modules[$n]: lesson id must use A-Z, 0-9, _ and - (max 50)";

                    continue;
                }
                if (isset($seen[$id])) {
                    $err[] = "lesson id $id is used twice";
                }
                $seen[$id] = true;
                if (! $text($l['title'] ?? null)) {
                    $err[] = "lesson $id: title";
                }
                if (! isset($videos[$l['video'] ?? ''])) {
                    $err[] = "lesson $id: video must be a key of \"videos\"";
                }
            }
        }

        return $err;
    }

    /** Video id when the address is a YouTube video (watch, youtu.be, shorts, live or embed), or null. */
    public static function youtubeId(?string $src): ?string
    {
        return preg_match('~^https?://(?:(?:www\.|m\.|music\.)?youtube(?:-nocookie)?\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', (string) $src, $m) ? $m[1] : null;
    }

    private static function quizErrors(mixed $q, int $moduleNumber, array &$seenIds): array
    {
        $err = [];
        $p = "modules[$moduleNumber].quiz";
        $text = fn ($v) => (is_string($v) && $v !== '') || (is_array($v) && $v && array_filter($v, fn ($s) => is_string($s) && $s !== '') === $v);
        if (! is_array($q)) {
            return ["$p: an object"];
        }
        $id = $q['id'] ?? null;
        if (! is_string($id) || ! preg_match(self::QUIZ_ID_RE, $id)) {
            $err[] = "$p.id: A-Z, 0-9, _ and - (max 40)";
        } elseif (isset($seenIds[$id])) {
            $err[] = "quiz id $id is used twice";
        } else {
            $seenIds[$id] = true;
        }
        if (! $text($q['title'] ?? null)) {
            $err[] = "$p.title: text";
        }
        if (isset($q['pass']) && (! is_numeric($q['pass']) || $q['pass'] < 0 || $q['pass'] > 100)) {
            $err[] = "$p.pass: 0 to 100";
        }
        if (isset($q['attempts']) && (! is_int($q['attempts']) || $q['attempts'] < 0)) {
            $err[] = "$p.attempts: 0 (unlimited) or more";
        }
        $questions = $q['questions'] ?? null;
        if (! is_array($questions) || ! $questions || ! array_is_list($questions)) {
            return [...$err, "$p.questions: a non-empty list"];
        }
        $qids = [];
        foreach ($questions as $i => $question) {
            $qp = "$p.questions[".($i + 1).']';
            $qid = $question['id'] ?? null;
            $type = $question['type'] ?? null;
            if (! is_string($qid) || ! preg_match(self::QUIZ_ID_RE, $qid) || isset($qids[$qid])) {
                $err[] = "$qp.id: unique, A-Z, 0-9, _ and -";
            }
            $qids[(string) $qid] = true;
            if (! in_array($type, self::QUIZ_TYPES, true)) {
                $err[] = "$qp.type: ".implode(', ', self::QUIZ_TYPES);

                continue;
            }
            if (! $text($question['text'] ?? null)) {
                $err[] = "$qp.text: text";
            }
            $answer = $question['answer'] ?? null;
            if ($type === 'single' || $type === 'multiple') {
                $options = $question['options'] ?? null;
                if (! is_array($options) || count($options) < 2 || ! array_is_list($options) || array_filter($options, fn ($o) => ! $text($o))) {
                    $err[] = "$qp.options: at least 2 texts";

                    continue;
                }
                $valid = fn ($v) => is_int($v) && $v >= 0 && $v < count($options);
                if ($type === 'single' && ! $valid($answer)) {
                    $err[] = "$qp.answer: the number of the right option (0 = first)";
                }
                if ($type === 'multiple' && (! is_array($answer) || ! $answer || array_filter($answer, fn ($v) => ! $valid($v)))) {
                    $err[] = "$qp.answer: list of right options (0 = first)";
                }
            } elseif ($type === 'truefalse' && ! is_bool($answer)) {
                $err[] = "$qp.answer: true or false";
            } elseif ($type === 'short' && (! is_array($answer) || ! $answer || array_filter($answer, fn ($v) => ! is_string($v) || trim($v) === ''))) {
                $err[] = "$qp.answer: list of accepted answers";
            }
            if (isset($question['explain']) && ! $text($question['explain'])) {
                $err[] = "$qp.explain: text";
            }
        }

        return $err;
    }
}

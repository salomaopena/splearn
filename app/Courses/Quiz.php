<?php

namespace App\Courses;

/** The quiz at the end of a module, and how it is graded. The format is in docs/COURSES.md. */
final class Quiz
{
    public readonly string $id;

    /** @var list<array<string, mixed>> with the right answers: never print them before reveals() */
    public readonly array $questions;

    /** Percentage needed to pass. */
    public readonly float $pass;

    /** 0 = no limit. */
    public readonly int $maxAttempts;

    /** @param int $module number of the module, from 1 */
    public function __construct(private readonly array $data, public readonly int $module, private readonly string|array $moduleTitle)
    {
        $this->id = $data['id'];
        $this->questions = $data['questions'];
        $this->pass = (float) ($data['pass'] ?? 50);
        $this->maxAttempts = (int) ($data['attempts'] ?? 0);
    }

    public function title(): string
    {
        return tr($this->data['title']);
    }

    public function moduleTitle(): string
    {
        return tr($this->moduleTitle);
    }

    /**
     * @param  array{count: int}|null  $result
     * @return int|null null = no limit
     */
    public function attemptsLeft(?array $result): ?int
    {
        return $this->maxAttempts === 0 ? null : max(0, $this->maxAttempts - ($result['count'] ?? 0));
    }

    /** The right answers show only when they can no longer help: after passing, or with no attempts left. */
    public function reveals(?array $result): bool
    {
        return ! empty($result['passed']) || $this->attemptsLeft($result) === 0;
    }

    /**
     * @param  array<string, mixed>  $posted  by question id, as the form sends them
     * @return array{answers: array<string, mixed>, correct: array<string, bool>, score: float, passed: bool}
     */
    public function grade(array $posted): array
    {
        $answers = $correct = [];
        foreach ($this->questions as $q) {
            $answers[$q['id']] = self::clean($q, $posted[$q['id']] ?? null);
            $correct[$q['id']] = self::isRight($q, $answers[$q['id']]);
        }
        $score = round(count(array_filter($correct)) / count($this->questions) * 100, 1);

        return ['answers' => $answers, 'correct' => $correct, 'score' => $score, 'passed' => $score >= $this->pass];
    }

    /** What was answered, in the type of the question. Null = not answered. */
    private static function clean(array $question, mixed $given): mixed
    {
        $option = function (mixed $v) use ($question): ?int {
            $n = filter_var($v, FILTER_VALIDATE_INT);

            return $n !== false && isset($question['options'][$n]) ? $n : null;
        };

        return match ($question['type']) {
            'single' => is_scalar($given) ? $option($given) : null,
            'multiple' => is_array($given) ? array_values(array_unique(array_filter(array_map($option, $given), 'is_int'))) : null,
            'truefalse' => in_array($given, ['1', '0'], true) ? $given === '1' : null,
            'short' => is_string($given) && trim($given) !== '' ? mb_substr(trim($given), 0, 200) : null,
        };
    }

    private static function isRight(array $question, mixed $answer): bool
    {
        if ($answer === null || $answer === []) {
            return false;
        }
        $right = $question['answer'];
        if ($question['type'] === 'multiple') {
            return ! array_diff($answer, $right) && ! array_diff($right, $answer);
        }

        return $question['type'] === 'short'
            ? in_array(normalize_text($answer), array_map(normalize_text(...), $right), true)
            : $answer === $right;
    }

    /** An answer as people read it. */
    public static function answerText(array $question, mixed $answer): string
    {
        if ($answer === null || $answer === []) {
            return __('quiz.no_answer');
        }

        return match ($question['type']) {
            'single', 'multiple' => implode(' · ', array_map(fn ($i) => tr($question['options'][$i] ?? ''), (array) $answer)),
            'truefalse' => __($answer ? 'quiz.true' : 'quiz.false'),
            'short' => (string) (is_array($answer) ? $answer[0] : $answer),
        };
    }
}

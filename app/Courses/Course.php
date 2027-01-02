<?php

namespace App\Courses;

/** One course folder: courses/<slug>/course.json. */
final class Course
{
    /** @param array<string, mixed> $data */
    public function __construct(public readonly string $slug, public readonly array $data) {}

    public function title(): string
    {
        return tr($this->data['title']);
    }

    public function lead(): ?string
    {
        return isset($this->data['lead']) ? tr($this->data['lead']) : null;
    }

    public function isDraft(): bool
    {
        return $this->data['status'] === 'draft';
    }

    /** Translation key of the level, or null. */
    public function levelKey(): ?string
    {
        return isset($this->data['level']) ? 'catalog.level_'.$this->data['level'] : null;
    }

    public function instructor(): ?string
    {
        return ($this->data['instructor'] ?? '') ?: null;
    }

    public function starts(): ?\DateTimeImmutable
    {
        return isset($this->data['starts']) ? new \DateTimeImmutable($this->data['starts']) : null;
    }

    public function ends(): ?\DateTimeImmutable
    {
        return isset($this->data['ends']) ? new \DateTimeImmutable($this->data['ends']) : null;
    }

    /** @return list<string> */
    public function tags(): array
    {
        return $this->data['tags'] ?? [];
    }

    public function coverUrl(): ?string
    {
        return isset($this->data['cover']) ? $this->fileUrl($this->data['cover']) : null;
    }

    /** Address of a file of the course; full addresses stay as they are. */
    public function fileUrl(string $path): string
    {
        return preg_match('#^https?://#', $path) ? $path : route('courses.file', [$this->slug, ltrim($path, '/')]);
    }

    /** Full path of a file kept in the course folder; null for addresses, missing files and anything outside the folder. */
    public function filePath(string $path): ?string
    {
        $root = realpath(config('splearn.paths.courses').'/'.$this->slug);
        $file = $root && ! preg_match('#^https?://#i', $path) ? realpath($root.'/'.$path) : false;

        return $file && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR) ? $file : null;
    }

    /** @return list<Quiz> in the order of the modules */
    public function quizzes(): array
    {
        $quizzes = [];
        foreach ($this->data['modules'] as $m => $module) {
            if (isset($module['quiz'])) {
                $quizzes[] = new Quiz($module['quiz'], $m + 1, $module['title']);
            }
        }

        return $quizzes;
    }

    public function quiz(string $id): ?Quiz
    {
        foreach ($this->quizzes() as $quiz) {
            if ($quiz->id === $id) {
                return $quiz;
            }
        }

        return null;
    }

    public function hasCertificate(): bool
    {
        return ($this->data['certificate'] ?? true) !== false;
    }

    /** Course grade needed for the certificate, or null when there is no minimum. */
    public function certificateGrade(): ?float
    {
        $minimum = (float) ($this->data['certificate_grade'] ?? 0);

        return $minimum > 0 && $this->quizzes() ? $minimum : null;
    }

    /** How students join: open, approval or closed. */
    public function enrollmentMode(): string
    {
        return $this->data['enrollment'] ?? 'open';
    }

    /** @return list<array{title: string, hours: ?float, lessons: list<string>}> lessons are their ids */
    public function modules(): array
    {
        return array_map(fn (array $m) => [
            'title' => tr($m['title']),
            'hours' => isset($m['hours']) ? (float) $m['hours'] : null,
            'lessons' => array_column($m['lessons'], 'id'),
        ], $this->data['modules']);
    }

    /** @return array<string, Lesson> every lesson in order, by id */
    public function lessons(): array
    {
        $lessons = [];
        foreach ($this->data['modules'] as $m => $module) {
            foreach ($module['lessons'] as $l) {
                $lessons[$l['id']] = new Lesson($l['id'], $m + 1, count($lessons) + 1, $l['title'], $module['title'], $this->data['videos'][$l['video']]);
            }
        }

        return $lessons;
    }

    /** The first lesson still to do, or the first of all when everything is done. */
    public function nextLesson(array $done): string
    {
        $ids = $this->lessonIds();

        return array_values(array_diff($ids, $done))[0] ?? $ids[0];
    }

    /** @return list<string> */
    public function lessonIds(): array
    {
        return array_merge(...array_column($this->modules(), 'lessons'));
    }

    public function hours(): float
    {
        return (float) array_sum(array_column($this->modules(), 'hours'));
    }
}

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

    public function coverUrl(): ?string
    {
        return isset($this->data['cover']) ? $this->fileUrl($this->data['cover']) : null;
    }

    /** Address of a file of the course; full addresses stay as they are. */
    public function fileUrl(string $path): string
    {
        return preg_match('#^https?://#', $path) ? $path : route('courses.file', [$this->slug, ltrim($path, '/')]);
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

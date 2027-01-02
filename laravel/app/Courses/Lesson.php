<?php

namespace App\Courses;

/** One lesson of a course.json, with its place in the course. */
final class Lesson
{
    /**
     * @param  int  $module  number of the module, from 1
     * @param  int  $position  number of the lesson in the whole course, from 1
     * @param  array<string, mixed>  $video  the entry of "videos" it uses
     */
    public function __construct(
        public readonly string $id,
        public readonly int $module,
        public readonly int $position,
        private readonly string|array $title,
        private readonly string|array $moduleTitle,
        public readonly array $video,
    ) {}

    public function title(): string
    {
        return tr($this->title);
    }

    public function moduleTitle(): string
    {
        return tr($this->moduleTitle);
    }

    public function duration(): string
    {
        return (string) ($this->video['duration'] ?? '');
    }
}

<?php

namespace App\Courses;

use App\Models\User;
use Illuminate\Support\Facades\Log;

/** The courses found in the courses folder, read once per request. */
class CourseRepository
{
    /** @var array<string, Course>|null */
    private ?array $all = null;

    /** @return array<string, Course> valid courses, by slug */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $this->all = [];
        foreach (glob(config('splearn.paths.courses').'/*/course.json') ?: [] as $file) {
            $slug = basename(dirname($file));
            $data = json_decode((string) file_get_contents($file), true);
            if ($errors = CourseValidator::errors($data, $slug)) {
                Log::warning("[course $slug] ".implode('; ', $errors));

                continue;
            }
            $this->all[$slug] = new Course($slug, $data);
        }

        return $this->all;
    }

    /** @return array<string, Course> published courses, plus the drafts for who edits courses */
    public function visibleTo(User $user): array
    {
        $drafts = $user->can('course.edit');

        return array_filter($this->all(), fn (Course $c) => $drafts || ! $c->isDraft());
    }
}

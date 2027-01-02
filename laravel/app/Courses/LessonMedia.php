<?php

namespace App\Courses;

/** What a lesson plays in the mode the student chose: the video, only the sound, or only the text. */
final class LessonMedia
{
    public const MODES = ['video', 'audio', 'text'];

    public readonly string $mode;

    public function __construct(private readonly Course $course, private readonly Lesson $lesson, string $wanted)
    {
        $wanted = in_array($wanted, self::MODES, true) ? $wanted : 'video';
        $this->mode = $wanted === 'audio' && ! $this->has('audio') ? 'video' : $wanted;
    }

    public function has(string $mode): bool
    {
        return $mode !== 'audio' || ! empty($this->lesson->video['audio']);
    }

    /** The file or address that plays, as written in course.json. Null in the text mode. */
    private function source(?string $mode = null): ?string
    {
        return match ($mode ?? $this->mode) {
            'text' => null,
            'audio' => $this->lesson->video['audio'],
            default => $this->lesson->video['src'],
        };
    }

    public function url(): ?string
    {
        return $this->source() === null ? null : $this->course->fileUrl($this->source());
    }

    public function type(): ?string
    {
        if ($this->mode === 'audio') {
            return str_ends_with(strtolower($this->source()), '.mp3') ? 'audio/mpeg' : 'audio/mp4';
        }

        return $this->lesson->video['type'] ?? null;
    }

    /** Id of the YouTube video, when it plays from there. */
    public function youtube(): ?string
    {
        return $this->mode === 'video' ? CourseValidator::youtubeId($this->source()) : null;
    }

    public function posterUrl(): ?string
    {
        return $this->mode !== 'text' && ! empty($this->lesson->video['poster']) ? $this->course->fileUrl($this->lesson->video['poster']) : null;
    }

    /** Captions in the language of the page. */
    public function captionsUrl(): ?string
    {
        $file = $this->lesson->video['captions'][app()->getLocale()] ?? null;

        return $file ? $this->course->fileUrl($file) : null;
    }

    /** @return list<array{start: float, text: string}> from the captions: in the language of the page, or in any other */
    public function transcript(): array
    {
        $captions = (array) ($this->lesson->video['captions'] ?? []);
        foreach ([$captions[app()->getLocale()] ?? null, ...array_values($captions)] as $file) {
            $path = $file ? $this->course->filePath($file) : null;
            if ($path && ($cues = Transcript::cues($path))) {
                return $cues;
            }
        }

        return [];
    }

    /** Size of a file kept in the course folder. */
    public function bytes(?string $mode = null): ?int
    {
        $path = ($source = $this->source($mode)) ? $this->course->filePath($source) : null;

        return $path ? (filesize($path) ?: null) : null;
    }

    /** YouTube videos cannot be kept on the device. */
    public function canSave(): bool
    {
        return ! $this->youtube();
    }

    /** @return list<string> files the device needs to play this lesson without internet */
    public function files(): array
    {
        $captions = array_map($this->course->fileUrl(...), array_values((array) ($this->lesson->video['captions'] ?? [])));

        return array_values(array_unique(array_filter([$this->url(), $this->posterUrl(), ...$captions])));
    }
}

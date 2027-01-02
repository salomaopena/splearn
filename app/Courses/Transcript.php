<?php

namespace App\Courses;

/** Reads the text of a lesson from its captions (.vtt): no extra file to write. */
class Transcript
{
    private const MAX_BYTES = 2_097_152;

    /** @return list<array{start: float, text: string}> */
    public static function cues(string $path): array
    {
        if (filesize($path) > self::MAX_BYTES) {
            return [];
        }
        $text = str_replace(["\r\n", "\r"], "\n", preg_replace('/^\xEF\xBB\xBF/', '', (string) file_get_contents($path)));
        $cues = [];
        foreach (preg_split('/\n{2,}/', $text) as $block) {
            $lines = explode("\n", trim($block));
            foreach ($lines as $i => $line) {
                if (! str_contains($line, '-->')) {
                    continue;
                }
                $start = self::seconds(trim(explode('-->', $line)[0]));
                $body = html_entity_decode(strip_tags(implode(' ', array_slice($lines, $i + 1))), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $body = trim((string) preg_replace('/\s+/u', ' ', $body));
                if ($start !== null && $body !== '') {
                    $cues[] = ['start' => $start, 'text' => $body];
                }
                break;
            }
        }

        return $cues;
    }

    /** "01:02:03.500" or "02:03.500" → seconds. */
    private static function seconds(string $time): ?float
    {
        if (! preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})(?:[.,](\d{1,3}))?$/', $time, $m)) {
            return null;
        }

        return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] + (float) ('0.'.($m[4] ?? '0'));
    }
}

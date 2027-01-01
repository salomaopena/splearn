<?php
/**
 * Lesson transcript, read from the captions (.vtt) the course already has: no extra file to write.
 * Used by pages/lessons.php ("Transcript" tab and the "Text only" mode).
 */
declare(strict_types=1);

/**
 * Cues of a local WebVTT file: [['start' => seconds, 'text' => plain text], ...].
 * Remote captions (https://…) are not fetched by the server: they give an empty list.
 */
function vtt_cues(array $course, ?string $path): array
{
    if ($path === null || preg_match('#^https?://#i', $path)) {
        return [];
    }
    $file = realpath($course['_dir'] . '/' . ltrim($path, '/'));
    $root = realpath($course['_dir']);
    if (!$file || !$root || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file) || filesize($file) > 2_097_152) {
        return [];
    }
    $text = str_replace(["\r\n", "\r"], "\n", ltrim((string) file_get_contents($file), "\xEF\xBB\xBF"));
    $cues = [];
    foreach (preg_split('/\n{2,}/', $text) as $block) {
        $lines = explode("\n", trim($block));
        foreach ($lines as $i => $line) {
            if (!str_contains($line, '-->')) {
                continue;
            }
            $start = vtt_seconds(trim(explode('-->', $line)[0]));
            $body  = implode(' ', array_slice($lines, $i + 1));
            $body  = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            if ($start !== null && $body !== '') {
                $cues[] = ['start' => $start, 'text' => $body];
            }
            break;
        }
    }
    return $cues;
}

/** "01:02:03.500" or "02:03.500" → seconds. */
function vtt_seconds(string $time): ?float
{
    if (!preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})(?:[.,](\d{1,3}))?$/', $time, $m)) {
        return null;
    }
    return (int) $m[1] * 3600 + (int) $m[2] * 60 + (int) $m[3] + (isset($m[4]) ? (float) ('0.' . $m[4]) : 0);
}

/** Lesson media mode chosen by the student on this device: video, audio or text. */
const MEDIA_MODES = ['video', 'audio', 'text'];

function media_mode(): string
{
    $mode = (string) ($_COOKIE['sp_media'] ?? 'video');
    return in_array($mode, MEDIA_MODES, true) ? $mode : 'video';
}

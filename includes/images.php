<?php
/**
 * Uploaded pictures (profile photos, course covers): decoded and drawn again with GD, so metadata
 * (GPS position, camera) and anything hidden in the file are dropped.
 */
declare(strict_types=1);

const IMAGE_MAX_PIXELS = 40_000_000;      // refuse "decompression bombs" before GD allocates them

/** Opens a JPG, PNG or WebP, upright. Returns [GdImage, null] or [null, 'gd' (no GD on the server) | 'type' (not a usable picture)]. */
function image_open(string $path): array
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
        return [null, 'gd'];
    }
    $info = @getimagesize($path);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
        || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > IMAGE_MAX_PIXELS) {
        return [null, 'type'];
    }
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
        IMAGETYPE_PNG  => @imagecreatefrompng($path),
        IMAGETYPE_WEBP => @imagecreatefromwebp($path),
    };
    if (!$src) {
        return [null, 'type'];
    }
    // Phone photos are often stored sideways with an EXIF "orientation" flag.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $src = match ($o) { 3 => imagerotate($src, 180, 0), 6 => imagerotate($src, -90, 0), 8 => imagerotate($src, 90, 0), default => $src } ?: $src;
    }
    return [$src, null];
}

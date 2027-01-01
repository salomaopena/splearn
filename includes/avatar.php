<?php
/**
 * Profile photos.
 *
 * The uploaded picture is decoded and drawn again with GD as a 256×256 WebP: metadata (GPS position,
 * camera) and anything hidden in the file are dropped. Files live in uploads/avatars/ under a name
 * signed with a secret key (storage/avatar.key), so they cannot be listed by guessing user ids.
 * Nothing is stored in the database: the name comes from the user id.
 */
declare(strict_types=1);

const AVATAR_SIZE      = 256;
const AVATAR_MAX_BYTES = 5_242_880;        // 5 MB upload
const AVATAR_MAX_PIXELS = 40_000_000;      // refuse "decompression bombs" before GD allocates them

function avatar_dir(): string
{
    return dirname(__DIR__) . '/uploads/avatars';
}

function avatar_key(): string
{
    return secret_key('avatar');
}

function avatar_file(int $userId): string
{
    return $userId . '-' . substr(hash_hmac('sha256', 'avatar:' . $userId, avatar_key()), 0, 24) . '.webp';
}

/** URL of the user's photo, or null when there is none. */
function avatar_url(int $userId): ?string
{
    static $cache = [];
    if (!array_key_exists($userId, $cache)) {
        $path = avatar_dir() . '/' . avatar_file($userId);
        $cache[$userId] = is_file($path) ? url('uploads/avatars/' . avatar_file($userId)) . '?v=' . filemtime($path) : null;
    }
    return $cache[$userId];
}

/** Photo, or initials when there is none. $class adds e.g. "avatar--lg". */
function user_avatar(int $userId, string $name, string $class = ''): string
{
    $cls = trim('avatar ' . $class);
    $src = $userId > 0 ? avatar_url($userId) : null;
    if ($src) {
        return '<span class="' . e($cls) . ' avatar--img"><img src="' . e($src) . '" alt="" loading="lazy" decoding="async"></span>';
    }
    return '<span class="' . e($cls) . '">' . e(user_initials($name)) . '</span>';
}

/**
 * Saves an uploaded photo ($_FILES entry). Returns null on success or a translation key.
 */
function avatar_save(int $userId, array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return ($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE ? 'avatar.err_size' : 'avatar.err_upload';
    }
    if ($file['size'] > AVATAR_MAX_BYTES) {
        return 'avatar.err_size';
    }
    return avatar_from_file($userId, $file['tmp_name']);
}

/** Also used by tools and tests: any local image file. */
function avatar_from_file(int $userId, string $path): ?string
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagewebp')) {
        return 'avatar.err_gd';
    }
    $info = @getimagesize($path);
    if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
        return 'avatar.err_type';
    }
    [$w, $h] = $info;
    if ($w < 1 || $h < 1 || $w * $h > AVATAR_MAX_PIXELS) {
        return 'avatar.err_type';
    }
    $src = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
        IMAGETYPE_PNG  => @imagecreatefrompng($path),
        IMAGETYPE_WEBP => @imagecreatefromwebp($path),
    };
    if (!$src) {
        return 'avatar.err_type';
    }
    // Phone photos are often stored sideways with an EXIF "orientation" flag.
    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $o = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($o) { 3 => imagerotate($src, 180, 0), 6 => imagerotate($src, -90, 0), 8 => imagerotate($src, 90, 0), default => null };
        if ($rotated) {
            imagedestroy($src);
            $src = $rotated;
            [$w, $h] = [imagesx($src), imagesy($src)];
        }
    }
    // Centre square, scaled to AVATAR_SIZE.
    $side = min($w, $h);
    $dst  = imagecreatetruecolor(AVATAR_SIZE, AVATAR_SIZE);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));       // transparent PNGs on white
    imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), AVATAR_SIZE, AVATAR_SIZE, $side, $side);
    imagedestroy($src);

    $dir = avatar_dir();
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return 'avatar.err_write';
    }
    $final = $dir . '/' . avatar_file($userId);
    $tmp   = $final . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $ok    = imagewebp($dst, $tmp, 82) && @rename($tmp, $final);
    imagedestroy($dst);
    if (!$ok) {
        @unlink($tmp);
        return 'avatar.err_write';
    }
    clearstatcache(true, $final);
    return null;
}

function avatar_delete(int $userId): void
{
    @unlink(avatar_dir() . '/' . avatar_file($userId));
    clearstatcache();
}

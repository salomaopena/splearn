<?php

namespace App\Support;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Profile photos: storage/app/private/avatars/<user id>.webp.
 * The picture is drawn again with GD, so its metadata (GPS position, camera) and anything hidden in the file are dropped.
 */
class Avatar
{
    private const SIZE = 256;

    public const MAX_BYTES = 5_242_880;

    private const MAX_PIXELS = 40_000_000;                // refuse "decompression bombs" before GD opens them

    public static function path(int $userId): string
    {
        return "avatars/$userId.webp";
    }

    /** The address is signed: nobody gets the photos of other people by trying numbers. */
    public static function url(User $user): ?string
    {
        $disk = Storage::disk('local');

        return $disk->exists(self::path($user->id))
            ? url(URL::signedRoute('avatar', ['user' => $user->id, 'v' => $disk->lastModified(self::path($user->id))], absolute: false))
            : null;
    }

    /** Returns null, or the translation key of the problem. */
    public static function save(User $user, ?UploadedFile $file): ?string
    {
        if (! $file?->isValid()) {
            return $file?->getError() === UPLOAD_ERR_INI_SIZE ? 'avatar.err_size' : 'avatar.err_upload';
        }
        if ($file->getSize() > self::MAX_BYTES) {
            return 'avatar.err_size';
        }
        if (! function_exists('imagewebp')) {
            return 'avatar.err_gd';
        }
        if (! $picture = self::open($file->getRealPath())) {
            return 'avatar.err_type';
        }

        // The square in the middle; transparent pictures on white.
        $side = min($w = imagesx($picture), $h = imagesy($picture));
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, (int) imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $picture, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);
        ob_start();
        imagewebp($square, null, 82);
        Storage::disk('local')->put(self::path($user->id), (string) ob_get_clean());

        return null;
    }

    public static function delete(User $user): void
    {
        Storage::disk('local')->delete(self::path($user->id));
    }

    /** Opens a JPG, PNG or WebP, upright. */
    private static function open(string $path): ?GdImage
    {
        $info = @getimagesize($path);
        if (! $info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $picture = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };
        // Phones often save the photo lying down, with a note of how to turn it.
        if ($picture && $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $angle = [3 => 180, 6 => -90, 8 => 90][(int) (@exif_read_data($path)['Orientation'] ?? 1)] ?? 0;
            $picture = $angle ? imagerotate($picture, $angle, 0) : $picture;
        }

        return $picture ?: null;
    }
}

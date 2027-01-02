<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Sends files of the shared folders (styles, themes, course media). Only these types, and never from another folder. */
class FileController extends Controller
{
    private const TYPES = [
        'css' => 'text/css; charset=utf-8', 'js' => 'text/javascript; charset=utf-8', 'woff' => 'font/woff', 'woff2' => 'font/woff2',
        'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon',
        'vtt' => 'text/vtt; charset=utf-8', 'pdf' => 'application/pdf',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'ogg' => 'audio/ogg',
    ];

    private const MEDIA = ['vtt', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'mp4', 'webm', 'mp3', 'm4a', 'ogg', 'pdf'];

    public function asset(string $path): BinaryFileResponse
    {
        return $this->send(config('splearn.paths.assets'), $path, array_keys(self::TYPES));
    }

    public function theme(string $path): BinaryFileResponse
    {
        return $this->send(config('splearn.paths.themes'), $path, ['css', 'svg', 'png', 'webp', 'ico', 'woff', 'woff2']);
    }

    /** course.json has the answers of the quizzes: it is not one of the types that can be opened. */
    public function course(string $slug, string $path): BinaryFileResponse
    {
        return $this->send(config('splearn.paths.courses').'/'.basename($slug), $path, self::MEDIA);
    }

    /** @param list<string> $allowed */
    private function send(string $root, string $path, array $allowed): BinaryFileResponse
    {
        $root = realpath($root);
        $file = $root ? realpath($root.DIRECTORY_SEPARATOR.$path) : false;
        $type = $file ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '';
        abort_unless($file && is_file($file) && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && in_array($type, $allowed, true), 404);

        $response = new BinaryFileResponse($file, 200, ['Content-Type' => self::TYPES[$type]], true, null, false, true);
        $response->setMaxAge(request()->has('v') ? 31536000 : 3600);
        if ($type === 'svg') {                            // an image, even when opened on its own: no scripts
            $response->headers->set('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'self'");
        }
        $response->isNotModified(request());

        return $response;
    }
}

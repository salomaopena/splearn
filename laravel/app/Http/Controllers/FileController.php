<?php

namespace App\Http\Controllers;

use App\Support\Avatar;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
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

    /** The scripts below the site's address decide which pages sw.js looks after, so it is served from there and not from assets/. */
    public function worker(): BinaryFileResponse
    {
        return $this->offlineFile('sw.js', 'text/javascript; charset=utf-8');
    }

    /** What sw.js shows without internet when the page was never opened on this device. */
    public function offlinePage(): BinaryFileResponse
    {
        return $this->offlineFile('offline.html', 'text/html; charset=utf-8');
    }

    private function offlineFile(string $name, string $type): BinaryFileResponse
    {
        $response = new BinaryFileResponse(config('splearn.paths.offline').'/'.$name, 200, ['Content-Type' => $type], true, null, false, true);
        $response->headers->set('Cache-Control', 'no-cache');
        $response->isNotModified(request());

        return $response;
    }

    /** Lets phones install the platform ("Add to home screen") and open it full screen. */
    public function manifest(): JsonResponse
    {
        $name = config('splearn.name');

        return response()->json([
            'name' => $name,
            'short_name' => $name,
            'description' => __('pwa.description'),
            'lang' => app()->getLocale(),
            'start_url' => route('courses.index'),
            'scope' => url('/').'/',
            'id' => url('/').'/',
            'display' => 'standalone',
            'background_color' => '#0B1120',
            'theme_color' => '#0B1120',
            'icons' => [
                ['src' => shared_asset('img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => shared_asset('img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
                ['src' => shared_asset('img/favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml'],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** A profile photo. The signature of the address is checked by the route. */
    public function avatar(int $user): BinaryFileResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists(Avatar::path($user)), 404);

        return new BinaryFileResponse($disk->path(Avatar::path($user)), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=31536000'], false);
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

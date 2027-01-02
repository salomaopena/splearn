<?php

namespace App\Http\Middleware;

use App\Support\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While public/install/ is on the server the site does not open: install first, then delete the folder.
 * SP_ENV=development turns this off (a git checkout always has the folder).
 */
class InstallGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('assets/*', 'themes/*')) {
            return $next($request);
        }
        if (! Installer::present()) {
            return config('app.key') ? $next($request) : self::page('setup.db_title', 'setup.db_missing', "php artisan key:generate\nphp artisan migrate\nphp artisan splearn:admin");
        }
        if ($request->is('install', 'install-folder') || app()->environment('development', 'testing')) {
            return $next($request);
        }

        return match (Installer::state()) {
            'new' => redirect(url('install').'/'),
            'locked' => self::page('setup.locked_title', 'setup.locked_text', '.env'),
            default => self::page('setup.blocked_title', 'setup.blocked_text', 'public/install/'),
        };
    }

    /** A page for when the platform cannot be used yet. It needs neither the database nor the theme. */
    public static function page(string $title, string $text, string $code): Response
    {
        return response()->view('setup.notice', compact('title', 'text', 'code'), 503, ['Cache-Control' => 'no-store', 'Retry-After' => '300']);
    }
}

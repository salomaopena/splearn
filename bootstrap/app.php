<?php

use App\Http\Middleware\ActiveAccount;
use App\Http\Middleware\FollowsCourse;
use App\Http\Middleware\InstallGuard;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Symfony\Component\HttpFoundation\Response;

// putenv() is shared by every site of the same Apache on Windows: another Laravel site (SP.edu, for example) would mix
// its .env with this one. The values stay in $_ENV and $_SERVER, which belong to each request.
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        then: fn () => require __DIR__.'/../routes/files.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append([SecurityHeaders::class, SetLocale::class, InstallGuard::class]);
        $middleware->encryptCookies(except: ['lang', 'sp_media', 'sp_save_data']);
        // Signed in, still active, and with the same password as when they signed in (a new password signs out other devices).
        $middleware->group('member', ['auth', 'auth.session', ActiveAccount::class]);
        $middleware->alias(['follows' => FollowsCourse::class]);
        $middleware->redirectGuestsTo(function (Request $request) {
            $request->session()->flash('flash', ['type' => 'info', 'message' => __('auth.login_required')]);

            return route('login');
        });
        $middleware->redirectUsersTo(fn () => route('courses.index'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontFlash(['current', 'db_pass']);
        // The form was open for too long: back to it with a message, instead of an error page.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 419 && ! $request->is('api/*') && ! $request->expectsJson()) {
                return back()->withInput($request->except(['password', 'password_confirmation', 'current', 'current_password', 'db_pass', '_token']))
                    ->with('flash', ['type' => 'danger', 'message' => __('auth.err_csrf')]);
            }

            return $response;
        });
    })->create();

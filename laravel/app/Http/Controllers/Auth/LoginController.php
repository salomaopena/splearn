<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $email = strtolower(self::text($request, 'email'));
        $limits = ['login:'.$email => config('splearn.throttle.email'), 'login-ip:'.$request->ip() => config('splearn.throttle.ip')];

        // Counted before the password is checked, so that many tries at the same time do not get past the limit.
        foreach ($limits as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max) || RateLimiter::hit($key, config('splearn.throttle.window') * 60) > $max) {
                throw ValidationException::withMessages(['form' => __('auth.err_throttled', ['n' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))])]);
            }
        }

        $disabled = false;
        $ok = Auth::attemptWhen(['email' => $email, 'password' => self::text($request, 'password')], function (User $user) use (&$disabled) {
            return ! ($disabled = ! $user->isActive());
        });
        if (! $ok) {
            throw ValidationException::withMessages(['form' => __($disabled ? 'auth.err_disabled' : 'auth.err_credentials')]);
        }

        RateLimiter::clear('login:'.$email);
        RateLimiter::decrement('login-ip:'.$request->ip());
        self::signedIn($request, $request->user());

        return redirect()->intended(route('courses.index'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('flash', ['type' => 'success', 'message' => __('auth.logged_out')]);
    }

    /** New session id (prevents session fixation), date of the sign-in and language of the e-mails sent to the user. */
    public static function signedIn(Request $request, User $user): void
    {
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'lang' => app()->getLocale()])->save();
    }
}

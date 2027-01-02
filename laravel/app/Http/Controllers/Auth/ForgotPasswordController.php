<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot');
    }

    /**
     * Same answer, in the same time, whether or not the account exists: the form cannot be used to find out who is
     * registered. The e-mail is sent after the page.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email:filter']], ['email' => __('auth.err_email')]);
        $email = strtolower($request->input('email'));
        $seconds = config('splearn.throttle.window') * 60;
        $allowed = RateLimiter::hit('forgot:'.$email, $seconds) <= config('splearn.throttle.email')
            && RateLimiter::hit('forgot-ip:'.$request->ip(), $seconds) <= config('splearn.throttle.ip');
        if ($allowed) {
            defer(fn () => Password::sendResetLink(['email' => $email, 'status' => 'active']));
        }

        return to_route('password.request')->with('flash', [
            'type' => 'success', 'message' => __('auth.forgot_sent', ['n' => config('auth.passwords.users.expire')]),
        ]);
    }
}

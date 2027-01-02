<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signs out an account that was disabled while in use. */
class ActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isActive()) {
            return $next($request);
        }
        Auth::logout();
        $request->session()->invalidate();
        abort_if($request->expectsJson(), 401);

        return to_route('login')->with('flash', ['type' => 'danger', 'message' => __('auth.err_disabled')]);
    }
}

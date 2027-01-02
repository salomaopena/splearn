<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\AcceptablePassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function __construct()
    {
        abort_unless(config('splearn.allow_registration'), 404);
    }

    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(self::text($request, 'email'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:filter', 'max:190', Rule::unique(User::class)],
            'password' => ['required', new AcceptablePassword($request->input('email'))],
            'password_confirmation' => ['same:password'],
        ], [
            'name' => __('auth.err_name'),
            'email' => __('auth.err_email'),
            'email.unique' => __('auth.err_email_taken'),
            'password.required' => __('auth.err_password_short'),
            'password_confirmation' => __('auth.err_password_match'),
        ]);

        if (RateLimiter::hit('register:'.$request->ip(), 3600) > config('splearn.throttle.register')) {
            throw ValidationException::withMessages(['form' => __('auth.err_register_limit')]);
        }

        $user = User::create(['name' => $data['name'], 'email' => $data['email'], 'password_hash' => $data['password']]);   // a student
        Auth::login($user);
        LoginController::signedIn($request, $user);

        return to_route('courses.index')->with('flash', ['type' => 'success', 'message' => __('auth.registered')]);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\AcceptablePassword;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;

class ResetPasswordController extends Controller
{
    public function create(Request $request, string $token): Response
    {
        $email = strtolower(self::text($request, 'email'));
        $user = User::where('email', $email)->where('status', 'active')->first();

        return response()->view('auth.reset', [
            'token' => $token,
            'email' => $email,
            'valid' => $user && self::broker($user, $token),
        ])->header('Referrer-Policy', 'no-referrer');     // the link must not leak to other sites
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(self::text($request, 'email'))]);
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string'],
            'password' => ['required', new AcceptablePassword($request->input('email'))],
            'password_confirmation' => ['same:password'],
        ], [
            'password.required' => __('auth.err_password_short'),
            'password_confirmation' => __('auth.err_password_match'),
        ]);

        $user = User::where('email', $data['email'])->where('status', 'active')->first();
        $broker = $user ? self::broker($user, $data['token']) : null;
        $status = Password::broker($broker)->reset(
            ['email' => $data['email'], 'status' => 'active', 'password' => $data['password'], 'token' => $data['token']],
            fn (User $user, string $password) => $user->forceFill(['password_hash' => $password])->save(),
        );
        if ($status !== Password::PASSWORD_RESET) {
            return to_route('password.request')->with('flash', ['type' => 'warning', 'message' => __('auth.reset_invalid')]);
        }
        Auth::logout();
        $request->session()->invalidate();

        return to_route('login')->with('flash', ['type' => 'success', 'message' => __('auth.reset_done')]);
    }

    /** Was the link sent to recover the password, or to who got an account from somebody else? Null = it is not valid. */
    private static function broker(User $user, string $token): ?string
    {
        foreach (array_keys(config('auth.passwords')) as $name) {
            if (Password::broker($name)->tokenExists($user, $token)) {
                return $name;
            }
        }

        return null;
    }
}

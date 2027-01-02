<?php

namespace App\Support;

use App\Mail\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

use function Illuminate\Support\defer;

/** Accounts created by somebody else. Nobody knows the first password: the person chooses one with the link they get. */
class Invitations
{
    /** Nobody knows it, so one is enough for a whole list: each hash takes a fraction of a second. */
    private static ?string $unknownPassword = null;

    public static function create(string $name, string $email, User $by, string $role = 'student'): User
    {
        $user = (new User)->forceFill([
            'name' => trim($name), 'email' => mb_strtolower($email), 'role' => $role, 'lang' => app()->getLocale(),
            'password_hash' => self::$unknownPassword ??= Hash::make(Str::random(64)),
        ]);
        $user->save();

        // After the page is answered. A long list may take longer than a page is allowed to.
        $mail = fn () => Mail::to($user->email)->locale($user->lang)->send(new Invitation($user, Password::broker('invitations')->createToken($user), $by->name));
        defer(function () use ($mail) {
            set_time_limit(120);
            $mail();
        });

        return $user;
    }
}

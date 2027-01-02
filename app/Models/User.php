<?php

namespace App\Models;

use App\Mail\PasswordLink;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $role student | teacher | admin
 * @property string $status active | disabled
 */
#[Fillable(['name', 'email', 'password_hash'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    protected $authPasswordName = 'password_hash';

    protected $rememberTokenName = '';

    protected $attributes = ['role' => 'student', 'status' => 'active'];

    /** A new password or address ends every link sent before. */
    protected static function booted(): void
    {
        static::updated(function (User $user) {
            if ($user->wasChanged(['password_hash', 'email'])) {
                foreach (config('auth.passwords') as $links) {
                    DB::table($links['table'])->where('email', $user->getOriginal('email'))->delete();
                }
            }
        });
    }

    protected function casts(): array
    {
        return ['password_hash' => 'hashed', 'last_login_at' => 'datetime', 'notify_email' => 'boolean'];
    }

    /** Does the role of this user have the permission? (config/roles.php; $user->can() and @can() ask here) */
    public function hasPermission(string $permission): bool
    {
        $permissions = config("roles.$this->role", []);

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** First letters of the first and last names; what is in brackets does not count. */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim(preg_replace('/\(.*?\)/', '', $this->name)));
        $last = count($words) > 1 ? Str::substr(end($words), 0, 1) : '';

        return Str::upper(Str::substr($words[0], 0, 1).$last) ?: '?';
    }

    /** Called by Laravel's password broker. */
    public function sendPasswordResetNotification($token): void
    {
        Mail::to($this->email)->send(new PasswordLink($this, $token));
    }
}

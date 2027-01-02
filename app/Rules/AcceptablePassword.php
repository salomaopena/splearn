<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Length rather than "symbols and capitals", as NIST SP 800-63B recommends, plus a short list of refused passwords. */
class AcceptablePassword implements ValidationRule
{
    public const MIN = 8;

    private const MAX_BYTES = 72;                         // bcrypt ignores anything after 72 bytes

    private const BLOCKED = [
        '12345678', '123456789', '1234567890', '87654321', '11111111', '00000000', '12341234',
        'password', 'password1', 'passw0rd', 'qwertyui', 'qwerty123', 'abcd1234', 'iloveyou',
        'palavrapasse', 'senha123', 'senha1234', 'angola123', 'luanda123', 'benfica1', 'admin123', 'welcome1',
    ];

    public function __construct(private readonly string $email = '') {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $value = is_string($value) ? $value : '';
        $lower = mb_strtolower($value);
        $local = mb_strtolower(strstr($this->email, '@', true) ?: '');
        $problem = match (true) {
            mb_strlen($value) < self::MIN => 'short',
            strlen($value) > self::MAX_BYTES => 'long',
            in_array($lower, self::BLOCKED, true), strlen($local) >= 4 && str_contains($lower, $local) => 'common',
            default => null,
        };
        if ($problem) {
            $fail(__('auth.err_password_'.$problem));
        }
    }
}

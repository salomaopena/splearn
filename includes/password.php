<?php
/**
 * Password rules (used by the web forms and by database/create-admin.php).
 * Length rather than "symbols and capitals", as NIST SP 800-63B recommends, plus a short blocklist.
 */

const PASSWORD_MIN = 8;
const PASSWORD_MAX_BYTES = 72;   // bcrypt ignores anything after 72 bytes

/** Returns null when the password is acceptable, or a reason code: short | long | common. */
function password_problem(string $password, string $email = ''): ?string
{
    if (mb_strlen($password) < PASSWORD_MIN) {
        return 'short';
    }
    if (strlen($password) > PASSWORD_MAX_BYTES) {
        return 'long';
    }
    $lower   = mb_strtolower($password);
    $blocked = [
        '12345678', '123456789', '1234567890', '87654321', '11111111', '00000000', '12341234',
        'password', 'password1', 'passw0rd', 'qwertyui', 'qwerty123', 'abcd1234', 'iloveyou',
        'palavrapasse', 'senha123', 'senha1234', 'angola123', 'luanda123', 'benfica1', 'admin123', 'welcome1',
    ];
    $local = strtolower(strstr($email, '@', true) ?: '');
    if (in_array($lower, $blocked, true) || ($local !== '' && strlen($local) >= 4 && str_contains($lower, $local))) {
        return 'common';
    }
    return null;
}

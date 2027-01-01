<?php
/**
 * Open Badges 3.0 (1EdTech): every certificate can also be downloaded as a signed, portable credential
 * that other platforms, wallets and employers can check without contacting us.
 *
 * Format: W3C Verifiable Credential 2.0, type OpenBadgeCredential, secured as a VC-JWT signed with RS256
 * (one of the two proof formats the standard accepts for conformance). The public key is in the JWT header
 * ("jwk") and in a public key set: badge.php?jwks. The student is identified by a salted SHA-256 hash of
 * the e-mail, never by the e-mail itself. See docs/BADGES.md.
 *
 * The private key is created on first use in storage/badge-key.pem (not served, not in git).
 * Keep a backup: losing it means old badges can no longer be checked against the published key.
 */
declare(strict_types=1);

const BADGE_CONTEXT = ['https://www.w3.org/ns/credentials/v2', 'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json'];

function badge_key_file(): string
{
    return dirname(__DIR__) . '/storage/badge-key.pem';
}

/** OpenSSL options: on Windows (XAMPP) PHP often cannot find openssl.cnf by itself. */
function badge_openssl_options(): array
{
    $opts = ['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
    $ini = php_ini_loaded_file() ? dirname(php_ini_loaded_file()) : null;   // C:\xampp\php under Apache and on the command line
    foreach ([getenv('OPENSSL_CONF') ?: null, $ini ? $ini . '/extras/ssl/openssl.cnf' : null,
              dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', dirname(PHP_BINARY, 2) . '/conf/openssl.cnf',
              dirname(PHP_BINARY, 2) . '/php/extras/ssl/openssl.cnf'] as $cnf) {
        if ($cnf && is_file($cnf)) {
            $opts['config'] = $cnf;
            break;
        }
    }
    return $opts;
}

/** The issuer's private key (created once). Null when OpenSSL cannot make one. */
function badge_private_key(): ?OpenSSLAsymmetricKey
{
    static $key = false;
    if ($key !== false) {
        return $key;
    }
    $file = badge_key_file();
    if (is_file($file)) {
        return $key = openssl_pkey_get_private((string) file_get_contents($file)) ?: null;
    }
    $opts = badge_openssl_options();
    $new  = @openssl_pkey_new($opts);
    if (!$new || !openssl_pkey_export($new, $pem, null, $opts)) {
        return $key = null;
    }
    $fh = @fopen($file, 'x');                           // another request may be writing it at the same time
    if ($fh) {
        fwrite($fh, $pem);
        fclose($fh);
        @chmod($file, 0600);
        return $key = $new;
    }
    return $key = (is_file($file) ? openssl_pkey_get_private((string) file_get_contents($file)) ?: null : null);
}

function b64url(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

/** Public key as a JWK, with its RFC 7638 thumbprint as "kid". */
function badge_jwk(): ?array
{
    $key = badge_private_key();
    if (!$key) {
        return null;
    }
    $rsa = openssl_pkey_get_details($key)['rsa'];
    $jwk = ['e' => b64url($rsa['e']), 'kty' => 'RSA', 'n' => b64url($rsa['n'])];      // members in thumbprint order
    $kid = b64url(hash('sha256', json_encode($jwk, JSON_UNESCAPED_SLASHES), true));
    return $jwk + ['kid' => $kid, 'use' => 'sig', 'alg' => 'RS256'];
}

function badge_url(string $query): string
{
    return absolute_url('badge.php?' . $query);
}

/** The platform as an Open Badges issuer Profile. */
function badge_issuer(bool $full = false): array
{
    $app    = config('app');
    $issuer = ['id' => badge_url('issuer'), 'type' => ['Profile'], 'name' => $app['name'], 'url' => absolute_url('')];
    if ($full) {
        $issuer = ['@context' => BADGE_CONTEXT] + $issuer + [
            'description' => t_lang((string) $app['default_lang'], 'badge.issuer_description'),
        ];
    }
    return $issuer;
}

/** What the badge stands for: completing a course. */
function badge_achievement(string $slug, string $title, float $hours, int $lessons, ?string $lead = null): array
{
    $lang = (string) config('app')['default_lang'];
    return [
        'id'              => badge_url('achievement=' . rawurlencode($slug)),
        'type'            => ['Achievement'],
        'achievementType' => 'Certificate',
        'name'            => $title,
        'description'     => $lead ?: t_lang($lang, 'badge.achievement_description', ['course' => $title]),
        'criteria'        => ['narrative' => t_lang($lang, 'badge.criteria', ['lessons' => $lessons, 'hours' => rtrim(rtrim(number_format($hours, 1, '.', ''), '0'), '.')])],
        'creator'         => badge_issuer(),
    ];
}

/** The credential (unsigned) for a certificate row, or null when it is revoked or the account is gone. */
function badge_credential(array $cert): ?array
{
    if ($cert['revoked_at']) {
        return null;
    }
    $stmt = db()->prepare('SELECT email FROM users WHERE id = ?');
    $stmt->execute([$cert['user_id']]);
    $email = $stmt->fetchColumn();
    if (!$email) {
        return null;
    }
    // Same salt every time for this certificate, so a badge downloaded twice is the same badge.
    $salt   = substr(hash_hmac('sha256', 'badge-salt:' . $cert['code'], (string) file_get_contents(badge_key_file())), 0, 16);
    $course = course_find($cert['course_slug']);
    $issued = (new DateTimeImmutable($cert['issued_at']))->setTimezone(new DateTimeZone('UTC'));
    return [
        '@context'  => BADGE_CONTEXT,
        'id'        => certificate_absolute_url($cert),
        'type'      => ['VerifiableCredential', 'OpenBadgeCredential'],
        'issuer'    => badge_issuer(),
        'validFrom' => $issued->format('Y-m-d\TH:i:s\Z'),
        'name'      => $cert['course_title'],
        'credentialSubject' => [
            'type'        => ['AchievementSubject'],
            'identifier'  => [[
                'type'         => 'IdentityObject',
                'identityHash' => 'sha256$' . hash('sha256', strtolower(trim((string) $email)) . $salt),
                'identityType' => 'emailAddress',
                'hashed'       => true,
                'salt'         => $salt,
            ]],
            'achievement' => badge_achievement($cert['course_slug'], $cert['course_title'], (float) $cert['hours'], (int) $cert['lessons'],
                                               $course ? (tr_lang($course['lead'] ?? '', (string) config('app')['default_lang']) ?: null) : null),
        ],
    ];
}

/** Signed VC-JWT (compact JWS, RS256), or null. */
function badge_jwt(array $cert): ?string
{
    $vc  = badge_credential($cert);
    $jwk = badge_jwk();
    if (!$vc || !$jwk) {
        return null;
    }
    $public = array_intersect_key($jwk, array_flip(['kty', 'n', 'e']));
    $header = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => badge_url('jwks') . '#' . $jwk['kid'], 'jwk' => $public];
    $claims = $vc + [
        'iss' => $vc['issuer']['id'],
        'jti' => $vc['id'],
        'nbf' => strtotime($vc['validFrom']),
    ];
    $input = b64url(json_encode($header, JSON_UNESCAPED_SLASHES)) . '.' . b64url(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    if (!openssl_sign($input, $sig, badge_private_key(), OPENSSL_ALGO_SHA256)) {
        return null;
    }
    return $input . '.' . b64url($sig);
}

/** Checks a VC-JWT made here: [payload, null] or [null, reason]. Used by tools and tests. */
function badge_verify(string $jwt): array
{
    $parts = explode('.', trim($jwt));
    if (count($parts) !== 3) {
        return [null, 'format'];
    }
    $dec = fn(string $s) => base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
    $header = json_decode((string) $dec($parts[0]), true);
    $claims = json_decode((string) $dec($parts[1]), true);
    $jwk    = badge_jwk();
    if (!is_array($header) || !is_array($claims) || ($header['alg'] ?? '') !== 'RS256' || !$jwk) {
        return [null, 'format'];
    }
    $pem = openssl_pkey_get_details(badge_private_key())['key'];
    if (openssl_verify($parts[0] . '.' . $parts[1], (string) $dec($parts[2]), $pem, OPENSSL_ALGO_SHA256) !== 1) {
        return [null, 'signature'];
    }
    return [$claims, null];
}

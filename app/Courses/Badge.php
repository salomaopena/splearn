<?php

namespace App\Courses;

use App\Models\Certificate;
use OpenSSLAsymmetricKey;

/**
 * A certificate as an Open Badge 3.0 (1EdTech), which other platforms, wallets and employers check without asking us:
 * a W3C Verifiable Credential 2.0 secured as a VC-JWT signed with RS256. The student is identified by a salted SHA-256 of
 * the e-mail, never by the e-mail. See docs/BADGES.md.
 *
 * The private key is created on first use (config "splearn.badge_key"). Keep a backup: without it, badges already given can
 * no longer be checked against the published key.
 */
class Badge
{
    public const CONTEXT = ['https://www.w3.org/ns/credentials/v2', 'https://purl.imsglobal.org/spec/ob/v3p0/context-3.0.3.json'];

    private static ?OpenSSLAsymmetricKey $key = null;

    /** Null when OpenSSL cannot make a key on this server. */
    private static function key(): ?OpenSSLAsymmetricKey
    {
        return self::$key ??= self::read() ?? self::create();
    }

    public static function available(): bool
    {
        return self::key() !== null;
    }

    private static function read(): ?OpenSSLAsymmetricKey
    {
        $file = config('splearn.badge_key');

        return is_file($file) ? (openssl_pkey_get_private((string) file_get_contents($file)) ?: null) : null;
    }

    private static function create(): ?OpenSSLAsymmetricKey
    {
        $file = config('splearn.badge_key');
        $options = ['private_key_bits' => 3072, 'private_key_type' => OPENSSL_KEYTYPE_RSA];
        // On Windows (XAMPP) PHP often does not find openssl.cnf by itself.
        $php = php_ini_loaded_file() ? dirname(php_ini_loaded_file()) : dirname(PHP_BINARY);
        if (! getenv('OPENSSL_CONF') && is_file($cnf = "$php/extras/ssl/openssl.cnf")) {
            $options['config'] = $cnf;
        }
        if (is_file($file) || ! ($new = @openssl_pkey_new($options)) || ! openssl_pkey_export($new, $pem, null, $options)) {
            return null;                                  // never replace a key that is there but cannot be read
        }
        // A whole file or none: another request may be doing the same.
        $part = $file.'.'.bin2hex(random_bytes(4));
        if (@file_put_contents($part, $pem) === false) {
            return null;
        }
        @chmod($part, 0600);
        if (! @link($part, $file) && ! is_file($file)) {
            @copy($part, $file);                          // disks without links
        }
        @unlink($part);

        return self::read();
    }

    /** The public key (JWK), with its RFC 7638 fingerprint as "kid". */
    public static function jwk(): array
    {
        $rsa = openssl_pkey_get_details(self::key())['rsa'];
        $jwk = ['e' => self::base64($rsa['e']), 'kty' => 'RSA', 'n' => self::base64($rsa['n'])];      // in the order of the fingerprint

        return $jwk + ['kid' => self::base64(hash('sha256', json_encode($jwk, JSON_UNESCAPED_SLASHES), true)), 'use' => 'sig', 'alg' => 'RS256'];
    }

    /** The platform, as who gives the badge. */
    public static function issuer(): array
    {
        return ['id' => mail_route('badges.issuer'), 'type' => ['Profile'], 'name' => config('splearn.name'), 'url' => config('splearn.public_url') ?? url('/')];
    }

    /** What the badge stands for: completing a course. */
    public static function achievement(string $slug, string $title, float $hours, int $lessons, ?string $lead): array
    {
        $text = fn (string $key, array $with) => __("badge.$key", $with, config('splearn.main_language'));

        return [
            'id' => mail_route('badges.achievement', ['slug' => $slug]),
            'type' => ['Achievement'],
            'achievementType' => 'Certificate',
            'name' => $title,
            'description' => $lead ?: $text('achievement_description', ['course' => $title]),
            'criteria' => ['narrative' => $text('criteria', ['lessons' => $lessons, 'hours' => $hours])],
            'creator' => self::issuer(),
        ];
    }

    /** The credential, not signed. The same certificate always gives the same one. */
    public static function credential(Certificate $certificate): array
    {
        $salt = substr(hash_hmac('sha256', 'badge-salt:'.$certificate->code, (string) file_get_contents(config('splearn.badge_key'))), 0, 16);
        $course = app(CourseRepository::class)->all()[$certificate->course_slug] ?? null;

        return [
            '@context' => self::CONTEXT,
            'id' => $certificate->publicUrl(),
            'type' => ['VerifiableCredential', 'OpenBadgeCredential'],
            'issuer' => self::issuer(),
            'validFrom' => $certificate->issued_at->copy()->utc()->format('Y-m-d\TH:i:s\Z'),
            'name' => $certificate->title(),
            'credentialSubject' => [
                'type' => ['AchievementSubject'],
                'identifier' => [[
                    'type' => 'IdentityObject',
                    'identityHash' => 'sha256$'.hash('sha256', strtolower(trim($certificate->user->email)).$salt),
                    'identityType' => 'emailAddress',
                    'hashed' => true,
                    'salt' => $salt,
                ]],
                'achievement' => self::achievement($certificate->course_slug, $certificate->title(), $certificate->hours, $certificate->lessons, $course?->lead()),
            ],
        ];
    }

    /** The signed badge: compact JWS, RS256. */
    public static function jwt(Certificate $certificate): string
    {
        $credential = self::credential($certificate);
        $jwk = self::jwk();
        $head = ['alg' => 'RS256', 'typ' => 'JWT', 'kid' => mail_route('badges.keys').'#'.$jwk['kid'], 'jwk' => array_intersect_key($jwk, ['kty' => 1, 'n' => 1, 'e' => 1])];
        $claims = $credential + ['iss' => $credential['issuer']['id'], 'jti' => $credential['id'], 'nbf' => $certificate->issued_at->getTimestamp()];
        $input = self::base64(json_encode($head, JSON_UNESCAPED_SLASHES)).'.'.self::base64(json_encode($claims, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        openssl_sign($input, $signature, self::key(), OPENSSL_ALGO_SHA256);

        return $input.'.'.self::base64($signature);
    }

    private static function base64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}

<?php
/**
 * Open Badges 3.0 endpoints (public, like certificate.php). See docs/BADGES.md.
 *   badge.php?c=CODE              the credential as JSON-LD (unsigned, to read)
 *   badge.php?c=CODE&format=jwt   the signed badge (VC-JWT) to download and keep in a wallet
 *   badge.php?issuer              the issuer profile
 *   badge.php?jwks                the issuer's public keys (JWK Set)
 *   badge.php?achievement=SLUG    what the badge stands for
 */
require __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/course.php';

header('X-Robots-Tag: noindex');
header('Access-Control-Allow-Origin: *');            // verifiers and wallets fetch these from other sites

function badge_send(mixed $data, int $status = 200, string $type = 'application/ld+json'): never
{
    http_response_code($status);
    header('Content-Type: ' . $type . '; charset=utf-8');
    echo is_string($data) ? $data : json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (!badge_private_key()) {
    badge_send(['error' => 'Open Badges are not available: OpenSSL could not create the signing key (see docs/BADGES.md).'], 503, 'application/json');
}

if (isset($_GET['jwks'])) {
    header('Cache-Control: public, max-age=3600');
    badge_send(['keys' => [badge_jwk()]], 200, 'application/jwk-set+json');
}

if (isset($_GET['issuer'])) {
    header('Cache-Control: public, max-age=3600');
    badge_send(badge_issuer(true));
}

if (isset($_GET['achievement'])) {
    $course = course_find((string) $_GET['achievement']);
    if (!$course || ($course['status'] ?? '') !== 'published' || ($course['certificate'] ?? true) === false) {
        badge_send(['error' => 'not found'], 404, 'application/json');
    }
    $lang   = (string) config('app')['default_lang'];
    $totals = course_totals($course);
    badge_send(['@context' => BADGE_CONTEXT] + badge_achievement($course['slug'], tr_lang($course['title'], $lang),
        (float) $totals['hours'], (int) $totals['lessons'], tr_lang($course['lead'] ?? '', $lang) ?: null));
}

$cert = certificate_by_code((string) ($_GET['c'] ?? ''));
if (!$cert) {
    badge_send(['error' => 'not found'], 404, 'application/json');
}
if ($cert['revoked_at']) {
    badge_send(['error' => 'revoked', 'revoked_at' => $cert['revoked_at']], 410, 'application/json');
}
if (($_GET['format'] ?? '') === 'jwt') {
    $jwt = badge_jwt($cert);
    if (!$jwt) {
        badge_send(['error' => 'not available'], 404, 'application/json');
    }
    header('Content-Disposition: attachment; filename="open-badge-' . certificate_code_format($cert['code']) . '.jwt"');
    badge_send($jwt, 200, 'application/vc+jwt');
}
$vc = badge_credential($cert);
$vc ? badge_send($vc) : badge_send(['error' => 'not available'], 404, 'application/json');

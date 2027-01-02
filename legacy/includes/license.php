<?php
/**
 * Checks the licence file of the paid modules. Offline: no call to any server.
 *
 * File format (config/license.json), language-neutral so a Python version reads the same file:
 *   { "payload": "<base64url of the JSON below>", "signature": "<base64url Ed25519 signature of the payload bytes>" }
 * Payload:
 *   { "v": 1, "id": "LIC-2026-0001", "licensee": "Escola X", "edition": "pro",
 *     "features": ["reports.institution"],   // or ["*"]
 *     "domains": ["escola.ao"],              // subdomains included; localhost always allowed
 *     "issued": "2026-12-14", "expires": "2027-12-14" }   // expires null = no end date
 *
 * The signature covers the exact payload bytes, so no JSON canonicalisation is needed.
 * A missing, wrong or expired licence only turns paid modules off: the core, the students'
 * access and all stored data are never affected.
 */

function license_b64decode(string $value): string|false
{
    $value = strtr($value, '-_', '+/');
    return base64_decode(str_pad($value, (int) ceil(strlen($value) / 4) * 4, '='), true);
}

function license_b64encode(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

/** Is this host covered by the licence domains? Local development hosts always are. */
function license_host_allowed(?string $host, array $domains): bool
{
    if ($host === null) {
        return true;                                     // command line: no host to check
    }
    $host = strtolower(preg_replace('/:\d+$/', '', $host));
    if (in_array($host, ['localhost', '127.0.0.1', '[::1]'], true) || preg_match('/\.(local|localhost|test)$/', $host)) {
        return true;
    }
    foreach ($domains as $domain) {
        $domain = strtolower((string) $domain);
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return true;
        }
    }
    return false;
}

/**
 * Verifies a licence file's content. Pure function (no globals), so it can be tested.
 * Returns ['state' => none|no_key|invalid|wrong_domain|expired|grace|valid, 'valid' => bool, 'license' => ?array]
 */
function license_verify(?string $json, ?string $publicKey, ?string $host, int $graceDays, ?int $now = null): array
{
    $result = fn(string $state, ?array $lic = null) => [
        'state' => $state, 'valid' => in_array($state, ['valid', 'grace'], true), 'license' => $lic,
    ];
    if ($json === null) {
        return $result('none');
    }
    $key = $publicKey ? license_b64decode($publicKey) : false;
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
        return $result('no_key');
    }
    $file      = json_decode($json, true);
    $payload   = is_array($file) && is_string($file['payload'] ?? null) ? license_b64decode($file['payload']) : false;
    $signature = is_array($file) && is_string($file['signature'] ?? null) ? license_b64decode($file['signature']) : false;
    if ($payload === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
        || !sodium_crypto_sign_verify_detached($signature, $payload, $key)) {
        return $result('invalid');
    }
    $lic = json_decode($payload, true);
    if (!is_array($lic) || ($lic['v'] ?? null) !== 1 || !is_array($lic['features'] ?? null)) {
        return $result('invalid');
    }
    if (!license_host_allowed($host, (array) ($lic['domains'] ?? []))) {
        return $result('wrong_domain', $lic);
    }
    if (!empty($lic['expires'])) {
        $end = strtotime($lic['expires'] . ' 23:59:59 UTC');
        $now ??= time();
        if ($end === false) {
            return $result('invalid');
        }
        if ($now > $end + $graceDays * 86400) {
            return $result('expired', $lic);
        }
        if ($now > $end) {
            return $result('grace', $lic);
        }
    }
    return $result('valid', $lic);
}

/** Licence of this installation (checked once per request). */
function license_status(): array
{
    static $status = null;
    if ($status === null) {
        $cfg    = config('license');
        $json   = is_file($cfg['file']) ? (string) file_get_contents($cfg['file']) : null;
        $host   = PHP_SAPI === 'cli' ? null : ($_SERVER['HTTP_HOST'] ?? '');
        $status = license_verify($json, $cfg['public_key'], $host, (int) $cfg['grace_days']);
    }
    return $status;
}

/** Does the licence include this paid feature? */
function license_has(string $feature): bool
{
    $status = license_status();
    if (!$status['valid']) {
        return false;
    }
    $features = $status['license']['features'];
    return in_array('*', $features, true) || in_array($feature, $features, true);
}

/*
 * Licence key: the same signed licence in one line, easy to send by e-mail and paste in Admin → Plugins.
 *   SP1.<base64url payload>.<base64url signature>
 * The JSON file content is accepted too. Both end up in config/license.json.
 */

const LICENSE_KEY_PREFIX = 'SP1.';

/** One-line key of a licence file array ['payload', 'signature']. */
function license_key_from_file(array $file): string
{
    return LICENSE_KEY_PREFIX . $file['payload'] . '.' . $file['signature'];
}

/** Licence file content (JSON) from what the partner pasted, or null when it is neither a key nor a licence file. */
function license_parse_input(string $input): ?string
{
    $input = trim($input);
    if ($input === '' || strlen($input) > 8192) {
        return null;
    }
    if ($input[0] === '{') {
        $file = json_decode($input, true);
        $ok   = is_array($file) && is_string($file['payload'] ?? null) && is_string($file['signature'] ?? null);
        return $ok ? license_file_json($file['payload'], $file['signature']) : null;
    }
    $key = preg_replace('/\s+/', '', $input);                 // keys pasted from an e-mail may be wrapped
    if (!preg_match('/^SP1\.([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)$/', $key, $m)) {
        return null;
    }
    return license_file_json($m[1], $m[2]);
}

function license_file_json(string $payload, string $signature): string
{
    return json_encode(['payload' => $payload, 'signature' => $signature], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}

/**
 * Checks a pasted key and, only if it is valid for this site, writes it to config/license.json
 * (atomically: a temporary file then rename). Returns the state of license_verify(), or 'format' / 'write'.
 */
function license_install(string $input, ?string $host): string
{
    $cfg  = config('license');
    $json = license_parse_input($input);
    if ($json === null) {
        return 'format';
    }
    $check = license_verify($json, $cfg['public_key'], $host, (int) $cfg['grace_days']);
    if (!$check['valid']) {
        return $check['state'];
    }
    $tmp = $cfg['file'] . '.' . bin2hex(random_bytes(4)) . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false || !@rename($tmp, $cfg['file'])) {
        @unlink($tmp);
        return 'write';
    }
    return $check['state'];
}

/** Removes the installed licence (paid modules stop; their data stays). */
function license_remove(): bool
{
    $file = config('license')['file'];
    return !is_file($file) || @unlink($file);
}

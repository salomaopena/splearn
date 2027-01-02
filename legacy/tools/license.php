<?php
/**
 * Licences for paid modules. For the maintainer only. Customers receive the one-line key (SP1.…) and paste it
 * in Admin → Plugins, or receive the file and put it in config/license.json.
 *
 *   php legacy/tools/license.php keygen <folder outside the project>
 *       Creates the signing key pair once. Prints the public key for legacy/config/license.php.
 *       Keep the .secret.key file private and backed up: whoever has it can sign licences.
 *
 *   php legacy/tools/license.php issue --key <file.secret.key> --licensee "Escola X" --features reports.institution
 *                               [--domains escola.ao] [--expires 2027-12-31] [--id LIC-2026-0001] [--out license.json]
 *       Signs a licence. --features "*" = every paid feature. Without --expires: no end date.
 *
 *   php legacy/tools/license.php verify [file]
 *       Checks a licence file (default config/license.json) with the public key of legacy/config/license.php.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
define('APP_ROOT', dirname(__DIR__, 2));
require dirname(__DIR__) . '/includes/license.php';
function config(string $name): array
{
    return require dirname(__DIR__) . "/config/$name.php";
}

function opt(string $name, ?string $default = null): ?string
{
    global $argv;
    $i = array_search("--$name", $argv, true);
    return $i !== false && isset($argv[$i + 1]) ? $argv[$i + 1] : $default;
}
function list_opt(?string $value): array
{
    return $value === null ? [] : array_values(array_filter(array_map('trim', explode(',', $value)), 'strlen'));
}

switch ($argv[1] ?? '') {
    case 'keygen':
        $dir = realpath($argv[2] ?? '') ?: exit("Usage: php legacy/tools/license.php keygen <existing folder outside the project>\n");
        $root = realpath(APP_ROOT);
        if (stripos(str_replace('\\', '/', $dir) . '/', str_replace('\\', '/', $root) . '/') === 0) {
            exit("Refused: the secret key must not be inside the project folder ($root).\n");
        }
        $file = $dir . DIRECTORY_SEPARATOR . 'sp-license.secret.key';
        if (file_exists($file)) {
            exit("$file already exists. A new key would invalidate every licence already issued.\n");
        }
        $pair = sodium_crypto_sign_keypair();
        file_put_contents($file, base64_encode(sodium_crypto_sign_secretkey($pair)) . "\n");
        @chmod($file, 0600);
        echo "Secret key: $file  (keep it private, back it up)\n";
        echo "Public key for legacy/config/license.php:\n    'public_key' => '" . base64_encode(sodium_crypto_sign_publickey($pair)) . "',\n";
        break;

    case 'issue':
        $keyFile = opt('key') ?? exit("--key <file.secret.key> is required\n");
        $secret  = base64_decode(trim((string) @file_get_contents($keyFile)), true);
        if ($secret === false || strlen($secret) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            exit("Not a valid secret key: $keyFile\n");
        }
        $expires = opt('expires');
        if ($expires !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires)) {
            exit("--expires must be YYYY-MM-DD\n");
        }
        $payload = [
            'v'        => 1,
            'id'       => opt('id', 'LIC-' . date('Ymd-His')),
            'licensee' => opt('licensee') ?? exit("--licensee is required\n"),
            'edition'  => 'pro',
            'features' => list_opt(opt('features')) ?: exit("--features is required (e.g. reports.institution or *)\n"),
            'domains'  => list_opt(opt('domains')),
            'issued'   => date('Y-m-d'),
            'expires'  => $expires,
        ];
        $bytes = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $file  = json_encode([
            'payload'   => license_b64encode($bytes),
            'signature' => license_b64encode(sodium_crypto_sign_detached($bytes, $secret)),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        if ($out = opt('out')) {
            file_put_contents($out, $file);
            echo "Written $out\n";
        } else {
            echo $file;
        }
        fwrite(STDERR, "Licence: $bytes\n");
        fwrite(STDERR, "Key to send (paste in Admin → Plugins):\n" . license_key_from_file(json_decode($file, true)) . "\n");
        break;

    case 'verify':
        $path   = $argv[2] ?? config('license')['file'];
        $json   = is_file($path) ? file_get_contents($path) : null;
        $status = license_verify($json, config('license')['public_key'], null, (int) config('license')['grace_days']);
        echo "State: {$status['state']}\n";
        if ($status['license']) {
            echo json_encode($status['license'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
        }
        exit($status['valid'] ? 0 : 1);

    default:
        exit("Usage: php legacy/tools/license.php keygen <folder> | issue --key <file> --licensee <name> --features <list> | verify [file]\n");
}

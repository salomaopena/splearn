<?php
/**
 * Licence for paid modules (docs/PLUGINS.md → "Paid modules").
 * The community edition needs nothing here: every free feature works without a licence.
 *
 * public_key: the maintainer's Ed25519 public key (base64). Only the matching private key,
 *             which never goes into the repository, can sign licences: php tools/license.php keygen
 * file:       the customer's licence file (ignored by git).
 * grace_days: paid modules keep working this many days after the expiry date.
 */
return [
    'public_key' => '01DYnhPQMKs4yw2y+pSlH2Rip4C74u5zI6qO1SUvlEQ=',
    'file'       => APP_ROOT . '/config/license.json',
    'grace_days' => 14,
];

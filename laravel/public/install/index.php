<?php

use App\Support\EnvFile;
use Illuminate\Http\Request;

/*
 * Web installer of SP.learn. Delete this folder after installing: the site stays blocked while it exists.
 * The pages are in App\Http\Controllers\InstallController; this file only makes sure Laravel can start.
 * Keep it readable by old PHP versions, so that the message below can be shown.
 */
$problem = null;
if (PHP_VERSION_ID < 80300) {
    $problem = 'O SP.learn precisa de PHP 8.3 ou mais recente (este servidor tem '.PHP_VERSION.'). Muda a versão no painel do alojamento. / SP.learn needs PHP 8.3 or later: change the version in your hosting panel.';
} elseif (! is_file(__DIR__.'/../../vendor/autoload.php')) {
    $problem = 'Falta a pasta vendor/. Copia outra vez todos os ficheiros do pacote. / The vendor/ folder is missing: copy every file of the package again.';
}
if ($problem !== null) {
    http_response_code(503);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SP.learn</title><p style="font:16px/1.5 system-ui;max-width:36em;margin:3em auto;padding:0 1em">'.$problem.'</p>';
    exit;
}

require __DIR__.'/../../vendor/autoload.php';
define('SPLEARN_INSTALL', true);
require __DIR__.'/../../bootstrap/web.php';

// Sessions need a key before there is an .env. If the folder is read-only, the page says so.
$key = (new EnvFile(dirname(__DIR__, 2).'/.env'))->ensureKey();
$_ENV['APP_KEY'] = $_SERVER['APP_KEY'] = $key;

(require_once __DIR__.'/../../bootstrap/app.php')->handleRequest(Request::capture());

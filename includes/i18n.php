<?php
/**
 * Picks the interface language:
 *   ?lang=xx  →  cookie "lang"  →  browser Accept-Language  →  default_lang
 * A ?lang= request saves the cookie and redirects to the same page without the parameter.
 */

$app       = config('app');
$available = array_keys($app['languages']);

if (isset($_GET['lang']) && in_array($_GET['lang'], $available, true)) {
    setcookie('lang', $_GET['lang'], [
        'expires'  => time() + 60 * 60 * 24 * 365,
        'path'     => base_url(),
        'samesite' => 'Lax',
    ]);
    header('Location: ' . current_url_with(['lang' => null]), true, 302);
    exit;
}

$lang = $_COOKIE['lang'] ?? null;

if (!in_array($lang, $available, true)) {
    $lang = null;
    foreach (explode(',', $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') as $part) {
        $code = strtolower(substr(trim($part), 0, 2));
        if (in_array($code, $available, true)) {
            $lang = $code;
            break;
        }
    }
    $lang ??= $app['default_lang'];
}

$GLOBALS['__lang']          = $lang;
$GLOBALS['__i18n']          = lang_read(APP_ROOT . "/lang/{$lang}.json");
$GLOBALS['__i18n_fallback'] = $lang === $app['fallback_lang']
    ? []
    : lang_read(APP_ROOT . "/lang/{$app['fallback_lang']}.json");

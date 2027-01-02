<?php
/**
 * On a real site an error is written to the PHP log and the visitor sees a plain page: no file names, queries or settings.
 * With SP_ENV=development (and on the command line) errors are shown as usual.
 */
if (PHP_SAPI !== 'cli' && env('SP_ENV') !== 'development') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');

    set_exception_handler(function (Throwable $e): void {
        error_log('[splearn] uncaught ' . $e);
        render_server_error();
    });
    register_shutdown_function(function (): void {
        $e = error_get_last();
        if ($e && ($e['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
            render_server_error();
        }
    });
}

/** It must work when anything else is broken: no translations, database or theme. */
function render_server_error(): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (headers_sent()) {
        return;
    }
    http_response_code(500);
    header('Cache-Control: no-store');
    if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/api/')) {
        header('Content-Type: application/json; charset=utf-8');
        echo '{"ok":false,"error":"server_error"}';
        return;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="pt"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>SP.learn</title>'
       . '<body style="font:16px/1.5 system-ui;background:#0B1120;color:#E2E8F0;display:grid;place-items:center;min-height:100vh;margin:0;padding:1rem;box-sizing:border-box">'
       . '<main style="max-width:520px"><h1 style="font-size:1.5rem">Algo correu mal</h1><p>O erro ficou registado. Tenta outra vez daqui a pouco.</p>'
       . '<p lang="en" style="color:#94A3B8">Something went wrong. The error was logged. Please try again shortly.</p></main></body></html>';
}

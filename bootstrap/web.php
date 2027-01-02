<?php

/*
 * Used by public/index.php and public/install/index.php before Laravel starts: the address of the site.
 * When the host cannot point the site at public/, the .htaccess above it does it, and "/public" must not show in links.
 */
(function (): void {
    if (PHP_SAPI === 'cli-server') {                     // php artisan serve: always the root of the address
        $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';

        return;
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')), '/');
    if (defined('SPLEARN_INSTALL')) {
        $dir = rtrim(str_replace('\\', '/', dirname($dir ?: '/')), '/');
    }
    $path = rawurldecode(strtok($_SERVER['REQUEST_URI'] ?? '/', '?') ?: '/');
    if (str_ends_with($dir, '/public') && ! str_starts_with($path.'/', $dir.'/')) {
        $dir = substr($dir, 0, -7);
    }
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $dir.'/index.php';
})();

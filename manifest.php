<?php
/**
 * Web app manifest: lets phones install the platform ("Add to home screen") and open it full screen.
 * The service worker (sw.js) adds offline use. See docs/OFFLINE.md.
 */
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/i18n.php';

$app = config('app');
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=3600');
echo json_encode([
    'name'             => $app['name'],
    'short_name'       => $app['name'],
    'description'      => t('pwa.description'),
    'lang'             => current_lang(),
    'start_url'        => url('pages/overview.php'),
    'scope'            => url(''),
    'id'               => url(''),
    'display'          => 'standalone',
    'background_color' => '#0B1120',
    'theme_color'      => '#0B1120',
    'icons'            => [
        ['src' => url('assets/img/icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => url('assets/img/icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ['src' => url('assets/img/favicon.svg'), 'sizes' => 'any', 'type' => 'image/svg+xml'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

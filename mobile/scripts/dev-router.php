<?php

/*
 * Development server for testing the Android app on a phone (docs/mobile-app.md §3):
 *
 *   php -S <PC LAN IP>:8000 -t public mobile/scripts/dev-router.php
 *
 * `php artisan serve` handles one request at a time and sends no caching headers, so the
 * phone downloaded every script, stylesheet and font again on every page (about 90 files,
 * 7.5 MB, about 10 s per page). This router serves public files with cache headers and
 * gzip, and hands everything else to Laravel. Never use it in production: there the web
 * server does this (see the caching rules in docs/mobile-app.md §7).
 */

$public = realpath(__DIR__.'/../../public');
$path = urldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = $path !== '/' ? realpath($public.$path) : false;

$types = [
    'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'json' => 'application/json',
    'map' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'ico' => 'image/x-icon',
    'woff2' => 'font/woff2', 'woff' => 'font/woff', 'ttf' => 'font/ttf', 'pdf' => 'application/pdf',
];
$ext = $file ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '';

// Only real files inside public/ with a known static type; anything else is Laravel's.
if (! $file || ! is_file($file) || ! str_starts_with($file, $public.DIRECTORY_SEPARATOR) || ! isset($types[$ext])) {
    $_SERVER['SCRIPT_FILENAME'] = $public.DIRECTORY_SEPARATOR.'index.php';
    require $public.'/index.php';

    return true;
}

$mtime = filemtime($file);
$etag = '"'.dechex($mtime).'-'.dechex(filesize($file)).'"';
header('Content-Type: '.$types[$ext]);
// ?v=<filemtime> URLs change whenever the file does, so they can be kept; the rest only briefly.
header('Cache-Control: public, '.(isset($_GET['v']) ? 'max-age=31536000, immutable' : 'max-age=300'));
header('ETag: '.$etag);
header('Last-Modified: '.gmdate('D, d M Y H:i:s', $mtime).' GMT');
header('Vary: Accept-Encoding');

if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
    http_response_code(304);

    return true;
}

$body = file_get_contents($file);
$text = in_array($ext, ['js', 'mjs', 'css', 'json', 'map', 'svg'], true);
if ($text && strlen($body) > 1024 && str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
    $body = gzencode($body, 6);
    header('Content-Encoding: gzip');
}
header('Content-Length: '.strlen($body));
echo $body;

return true;

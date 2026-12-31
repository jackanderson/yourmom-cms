<?php
declare(strict_types=1);
chdir(__DIR__);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');
if (str_contains($path, '\\') || str_contains($path, "\0") || preg_match('~(?:^|/)[._]|\.(?:ini|meta|log|json|lock)$~i', $path)) {
    http_response_code(404); exit;
}
// Serve only explicit theme assets directly. Every content request uses the CMS.
if (preg_match('~^/(?:site\.(?:css|js)|favicon\.(?:ico|gif)|img/[a-zA-Z0-9_-]+\.(?:png|jpg|gif))$~D', $path)) {
    $file = realpath(__DIR__ . $path);
    if ($file && !is_link(__DIR__ . $path) && str_starts_with(str_replace('\\','/',$file), str_replace('\\','/',__DIR__) . '/')) return false;
    http_response_code(404); exit;
}
if (preg_match('~\.(?:php|md)$~i', $path) && $path !== '/index.php') { http_response_code(404); exit; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
require __DIR__ . '/index.php';

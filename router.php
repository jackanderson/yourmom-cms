<?php
// PHP development server: php -S 127.0.0.1:8080 router.php
chdir(__DIR__);
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (preg_match('~(?:^|/)\.|\.(?:ini|meta|log)$~i', $path)) {
    http_response_code(404); exit;
}
$file = realpath(__DIR__ . $path);
$root = str_replace(chr(92), '/', __DIR__) . '/';
if ($file && $file !== __DIR__ && !str_starts_with(str_replace(chr(92), '/', $file), $root)) {
    http_response_code(404); exit;
}
if ($file && is_file($file)) { return false; }
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
require __DIR__ . '/index.php';

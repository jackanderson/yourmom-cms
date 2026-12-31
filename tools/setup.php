<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$path = getenv('CMS_CONFIG') ?: dirname(__DIR__) . '/config.ini';
$config = is_file($path) ? parse_ini_file($path, true, INI_SCANNER_RAW) : parse_ini_file(dirname(__DIR__) . '/config.example.ini', true, INI_SCANNER_RAW);
if (in_array('--migrate', $argv, true)) {
    $password = $config['site']['adminpass'] ?? '';
    if (strlen($password) < 12 || $password === 'CHANGE_ME') { fwrite(STDERR, "Set a new password with php tools/setup.php instead.\n"); exit(1); }
} else {
    fwrite(STDERR, "New administrator password (12–72 bytes; input may be visible in this terminal): ");
    $password = rtrim(fgets(STDIN) ?: '', "\r\n");
    if (strlen($password)<12 || strlen($password)>72) { fwrite(STDERR,"Password must contain 12–72 bytes.\n"); exit(1); }
}
$config['site']['admin_password_hash'] = password_hash($password, PASSWORD_DEFAULT);
unset($config['site']['adminpass'], $config['site']['cryptpass'], $config['database']);
$text = '';
foreach ($config as $section=>$values) {
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $section) || !is_array($values)) continue;
    $text .= '['.$section."]\n";
    foreach ($values as $key=>$value) {
        if (!preg_match('/^[a-zA-Z0-9_]+$/D', (string)$key) || !is_scalar($value)) continue;
        $text .= $key.'="'.str_replace(['\\','"',"\r","\n"],['\\\\','\\"','',' '],(string)$value)."\"\n";
    }
    $text .= "\n";
}
$temporary = tempnam(dirname($path), '.config-');
file_put_contents($temporary, $text); chmod($temporary,0600);
if (!rename($temporary,$path)) { unlink($temporary); throw new RuntimeException('Cannot replace configuration'); }
echo "Configuration saved. Old administrator sessions are invalidated.\n";

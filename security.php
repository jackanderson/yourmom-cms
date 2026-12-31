<?php
declare(strict_types=1);

function failRequest(int $status, string $message): never {
    http_response_code($status);
    header('Content-Type: text/plain; charset=UTF-8');
    exit($message);
}
function h(mixed $value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function privateDirectory(): string {
    static $directory;
    if ($directory) return $directory;
    $candidate = getenv('CMS_DATA_DIR') ?: dirname(__DIR__) . '/.cms-data-' . substr(hash('sha256', __DIR__), 0, 16);
    if (!is_dir($candidate) && !mkdir($candidate, 0700, true)) throw new RuntimeException('Cannot create private data directory');
    $directory = realpath($candidate);
    $root = str_replace('\\', '/', realpath(__DIR__)) . '/';
    $resolved = str_replace('\\', '/', $directory) . '/';
    if (str_starts_with(strtolower($resolved), strtolower($root))) throw new RuntimeException('CMS_DATA_DIR must be outside the website');
    return $directory;
}
// A stable lock protects the entire read/modify/atomic-replace transaction.
function updateJson(string $path, callable $update): mixed {
    if (is_link($path) || is_link($path . '.lock')) throw new RuntimeException('Invalid storage path');
    $lock = fopen($path . '.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Cannot lock storage');
    $temporary = null;
    try {
        $data = is_file($path) ? json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR) : [];
        $result = $update($data);
        $temporary = tempnam(dirname($path), '.write-');
        if (file_put_contents($temporary, json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)) === false) throw new RuntimeException('Cannot write storage');
        chmod($temporary, 0600);
        if (!rename($temporary, $path)) throw new RuntimeException('Cannot replace storage');
        return $result;
    } finally {
        if ($temporary && is_file($temporary)) unlink($temporary);
        flock($lock, LOCK_UN); fclose($lock);
    }
}
function rateLimit(string $action, int $limit, int $window): void {
    $key = $action . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $allowed = updateJson(privateDirectory() . '/limits.json', function (&$data) use ($key, $action, $limit, $window) {
        $now = time();
        foreach ($data as $id => $entry) if ($entry['until'] <= $now) unset($data[$id]);
        // Bound state even under requests from many addresses; fail closed when full.
        if (!isset($data[$key]) && count($data) >= 10000) return false;
        $global = 'global:' . $action;
        foreach ([$key, $global] as $id) {
            if (!isset($data[$id])) $data[$id] = ['until' => $now + $window, 'count' => 0];
        }
        if ($data[$key]['count'] >= $limit || $data[$global]['count'] >= $limit * 100) return false;
        $data[$key]['count']++; $data[$global]['count']++;
        return true;
    });
    if (!$allowed) { header('Retry-After: ' . $window); failRequest(429, 'Too many requests. Try again later.'); }
}
function startSecureSession(): void {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    $localHost = preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]+)?$/i', $_SERVER['HTTP_HOST'] ?? '') === 1;
    if (!$https && !($loopback && $localHost)) failRequest(403, 'HTTPS is required outside localhost.');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; media-src 'self'; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    header('Cache-Control: no-store');
    if ($https) header('Strict-Transport-Security: max-age=31536000');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '3600');
    $sessions = privateDirectory() . '/sessions';
    if (!is_dir($sessions)) mkdir($sessions, 0700);
    session_save_path($sessions);
    session_name('cms_session');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $now = time();
    if (isset($_SESSION['created']) && ($now - $_SESSION['created'] > 28800 || $now - $_SESSION['seen'] > 1800)) {
        $_SESSION = []; session_regenerate_id(true);
    }
    $_SESSION['created'] ??= $now;
    $_SESSION['seen'] = $now;
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function requireMutation(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { header('Allow: POST'); failRequest(405, 'Use POST.'); }
    $token = $_POST['csrf'] ?? '';
    if (!is_string($token) || !hash_equals($_SESSION['csrf'], $token)) failRequest(403, 'Invalid request token. Reload the page.');
}
function jsonResponse(mixed $data): never {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

<?php
declare(strict_types=1);

/**
 * PYP Encoder UI - shared bootstrap: constants, PYP encoder library, helpers, auth and settings.
 */

define('APP_ROOT', dirname(__DIR__));
define('APP_VERSION', '1.0.0');
define('DATA_DIR', rtrim((string)(getenv('ENCODER_DATA_DIR') ?: APP_ROOT . '/data'), '/\\'));

date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', getenv('ENCODER_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');

// Vendored ProtectYourePHP encoder (MIT). Keep the src/ + loader/ layout: Encoder.php loads ../loader/pyp-loader.php.
require_once APP_ROOT . '/lib/pyp-encoder/loader/pyp-loader.php';
require_once APP_ROOT . '/lib/pyp-encoder/src/Obfuscator.php';
require_once APP_ROOT . '/lib/pyp-encoder/src/Encoder.php';
require_once APP_ROOT . '/lib/pyp-encoder/src/LicenseServer.php';

/** User-facing error: its message is safe to show in the UI. */
final class AppException extends RuntimeException
{
}

// ---------------------------------------------------------------------------
// Data directory and small file helpers
// ---------------------------------------------------------------------------

function data_path(string $rel = ''): string
{
    return $rel === '' ? DATA_DIR : DATA_DIR . '/' . ltrim($rel, '/');
}

function ensure_data_dirs(): void
{
    foreach ([DATA_DIR, data_path('projects'), data_path('builds'), data_path('uploads'), data_path('work'), data_path('ratelimit')] as $dir) {
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException('Cannot create data directory: ' . $dir . ' (make it writable for PHP or set ENCODER_DATA_DIR)');
        }
    }
    @chmod(DATA_DIR, 0700);
    $guard = data_path('.htaccess');
    if (!is_file($guard)) {
        @file_put_contents($guard, "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\n");
    }
}

function atomic_write(string $path, string $content, int $mode = 0600): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create directory: ' . $dir);
    }
    $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
    $old = umask(0077);
    try {
        $ok = file_put_contents($tmp, $content, LOCK_EX) === strlen($content);
    } finally {
        umask($old);
    }
    if (!$ok || !@chmod($tmp, $mode) || !@rename($tmp, $path)) {
        @unlink($tmp);
        throw new RuntimeException('Cannot write file: ' . $path . ' (check permissions of the data directory)');
    }
}

// ---------------------------------------------------------------------------
// Settings (data/config.json) and authentication
// ---------------------------------------------------------------------------

function settings(): array
{
    if (!isset($GLOBALS['__config_cache'])) {
        $file = data_path('config.json');
        $c = is_file($file) ? json_decode((string)@file_get_contents($file), true) : [];
        $GLOBALS['__config_cache'] = is_array($c) ? $c : [];
    }
    return $GLOBALS['__config_cache'];
}

function settings_save(array $config): void
{
    $GLOBALS['__config_cache'] = $config;
    ensure_data_dirs();
    atomic_write(data_path('config.json'), json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n", 0600);
}

function admin_exists(): bool
{
    $c = settings();
    return !empty($c['password_hash']) && is_string($c['password_hash']);
}

function password_hash_value(string $password): string
{
    return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

/**
 * Optional unattended provisioning: ENCODER_ADMIN_USER / ENCODER_ADMIN_PASSWORD create the first admin
 * when no admin exists yet (useful for Docker / automated deployments).
 */
function provision_admin_from_env(): void
{
    if (admin_exists()) {
        return;
    }
    $pw = (string)(getenv('ENCODER_ADMIN_PASSWORD') ?: '');
    if ($pw === '') {
        return;
    }
    if (strlen($pw) < 8) {
        return;
    }
    $user = trim((string)(getenv('ENCODER_ADMIN_USER') ?: 'admin')) ?: 'admin';
    $c = settings();
    $c['username'] = $user;
    $c['password_hash'] = password_hash_value($pw);
    $c['created_at'] = gmdate('c');
    settings_save($c);
}

function start_admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = request_is_https();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('pypencoder');
    session_set_cookie_params([
        'lifetime' => 0,
        // '/' also works when the URL is rewritten to public/ (the script path then differs from the URL).
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
}

function request_is_https(): bool
{
    $https = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (string)($_SERVER['SERVER_PORT'] ?? '') === '443';
    if (!$https && getenv('ENCODER_TRUST_PROXY')) {
        $proto = trim(explode(',', (string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]);
        if (strtolower($proto) === 'https') {
            $https = true;
        }
    }
    return $https;
}

function current_admin(): ?string
{
    if (empty($_SESSION['admin']) || !is_string($_SESSION['admin'])) {
        return null;
    }
    $idle = (int)(getenv('ENCODER_SESSION_IDLE') ?: 43200);
    if ($idle > 0 && isset($_SESSION['seen']) && time() - (int)$_SESSION['seen'] > $idle) {
        unset($_SESSION['admin'], $_SESSION['seen']); // keep the session so a flash message survives
        return null;
    }
    $_SESSION['seen'] = time();
    return $_SESSION['admin'];
}

function admin_login(string $username): void
{
    session_regenerate_id(true);
    $_SESSION['admin'] = $username;
    $_SESSION['seen'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function admin_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

// ---------------------------------------------------------------------------
// Request helpers, CSRF, flash messages, URLs
// ---------------------------------------------------------------------------

function e(mixed $v): string
{
    return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function url(string $page, array $params = []): string
{
    return '?page=' . rawurlencode($page) . ($params ? '&' . http_build_query($params) : '');
}

/** URL path of the directory that contains the running index.php / license-api.php. */
function app_base_path(): string
{
    $dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php')));
    $dir = rtrim($dir, '/');
    return $dir === '.' ? '' : $dir;
}

/** Absolute public base URL (no trailing slash): configured value, env, or derived from the request. */
function base_url(): string
{
    $configured = trim((string)(settings()['base_url'] ?? ''));
    if ($configured === '') {
        $configured = trim((string)(getenv('ENCODER_BASE_URL') ?: ''));
    }
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? ($_SERVER['SERVER_NAME'] ?? 'localhost'));
    if (!preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host)) {
        $host = 'localhost';
    }
    return (request_is_https() ? 'https' : 'http') . '://' . $host . app_base_path();
}

function builtin_license_url(): string
{
    return base_url() . '/license-api.php';
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/assets/' . $path;
    $v = is_file($file) ? (string)filemtime($file) : APP_VERSION;
    return app_base_path() . '/assets/' . rawurlencode($path) . '?v=' . rawurlencode($v);
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['_token'] ?? '';
    if (!is_string($sent) || $sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Invalid or expired form token. Go back, reload the page and try again.\n";
        exit;
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type:string,message:string}> */
function flash_pull(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($f) ? $f : [];
}

function query_string(string $key, string $default = ''): string
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function post_string(string $key, string $default = ''): string
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $default;
}

function format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return round($bytes / 1048576, 2) . ' MB';
}

function format_date(?string $iso, bool $withTime = true): string
{
    if (!$iso) {
        return '—';
    }
    $ts = strtotime($iso);
    if ($ts === false) {
        return (string)$iso;
    }
    return gmdate($withTime ? 'Y-m-d H:i' : 'Y-m-d', $ts) . ' UTC';
}

function project_valid_id(string $id): bool
{
    return (bool)preg_match('/^[A-Za-z0-9_-]{4,64}$/', $id);
}

// Load the page modules that build on these helpers.
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/encode.php';
require_once __DIR__ . '/ui.php';

<?php
declare(strict_types=1);

$appConfig = require __DIR__ . '/../config/app.php';
$apiConfig = require __DIR__ . '/../config/api.php';

date_default_timezone_set($appConfig['timezone'] ?? 'Asia/Jakarta');

function app_config(?string $key = null, $default = null)
{
    global $appConfig;
    if ($key === null) {
        return $appConfig;
    }
    return $appConfig[$key] ?? $default;
}

function api_config(?string $key = null, $default = null)
{
    global $apiConfig;
    if ($key === null) {
        return $apiConfig;
    }
    return $apiConfig[$key] ?? $default;
}

function is_https_request(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function app_base_path(): string
{
    $configured = (string) app_config('base_path', '');
    if ($configured !== '') {
        return rtrim('/' . ltrim($configured, '/'), '/');
    }

    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $dir = str_replace('\\', '/', dirname($scriptName));
    if ($dir === '.' || $dir === '/') {
        $dir = '';
    }
    if (substr($dir, -4) === '/api') {
        $dir = substr($dir, 0, -4);
    }
    return rtrim($dir, '/');
}

function app_url(string $path = ''): string
{
    $base = app_base_path();
    $cleanPath = ltrim($path, '/');
    if ($cleanPath === '') {
        return $base !== '' ? $base . '/' : '/';
    }
    return ($base !== '' ? $base : '') . '/' . $cleanPath;
}

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $sessionCfg = app_config('session', []);
    $isHttps = is_https_request();

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');

    if (!empty($sessionCfg['name'])) {
        session_name((string) $sessionCfg['name']);
    }

    $cookiePath = app_base_path();
    $cookiePath = $cookiePath === '' ? '/' : $cookiePath . '/';

    session_set_cookie_params([
        'lifetime' => (int) ($sessionCfg['lifetime'] ?? 28800),
        'path' => $cookiePath,
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => (string) ($sessionCfg['samesite'] ?? 'Lax'),
    ]);

    session_start();
}

start_secure_session();

function send_no_cache_headers(): void
{
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private');
    header('Pragma: no-cache');
    header('Expires: 0');
}

function json_response(array $payload, int $statusCode = 200): void
{
    send_no_cache_headers();
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_http_method(string $method): void
{
    $actual = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    if ($actual !== strtoupper($method)) {
        json_response([
            'success' => false,
            'message' => 'Metode HTTP tidak diizinkan.',
        ], 405);
    }
}

function str_contains_compat(string $haystack, string $needle): bool
{
    return $needle === '' || strpos($haystack, $needle) !== false;
}

function read_request_body(): array
{
    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains_compat($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
    return $_POST;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    if ($token === null || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals((string) $_SESSION['csrf_token'], $token);
}

function require_csrf_token(?array $body = null): void
{
    $headerToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
    $bodyToken = is_array($body) ? ($body['csrf_token'] ?? null) : null;
    $candidate = is_string($headerToken) && $headerToken !== ''
        ? $headerToken
        : (is_string($bodyToken) ? $bodyToken : null);

    if (!verify_csrf_token($candidate)) {
        json_response([
            'success' => false,
            'message' => 'Sesi keamanan tidak valid. Muat ulang halaman lalu coba kembali.',
        ], 403);
    }
}

function haversine_meters(float $lat1, float $lon1, float $lat2, float $lon2): float
{
    $earthRadiusMeters = 6371000.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLon = deg2rad($lon2 - $lon1);

    $a = sin($dLat / 2) * sin($dLat / 2)
        + cos(deg2rad($lat1)) * cos(deg2rad($lat2))
        * sin($dLon / 2) * sin($dLon / 2);

    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadiusMeters * $c;
}

<?php
declare(strict_types=1);

function is_logged_in(): bool
{
    return !empty($_SESSION['hr_auth'])
        && is_array($_SESSION['hr_auth'])
        && !empty($_SESSION['hr_auth']['token'])
        && !empty($_SESSION['hr_auth']['ad_user_id']);
}

function login_user_session(array $resultData, ?string $apiSessionCookie = null): void
{
    session_regenerate_id(true);
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    $_SESSION['hr_auth'] = [
        'ad_user_id' => (string) ($resultData['ad_user_id'] ?? ''),
        'ad_user_name' => (string) ($resultData['ad_user_name'] ?? ''),
        'forca_deviceid' => (string) ($resultData['forca_deviceid'] ?? ''),
        'ad_org_id' => (string) ($resultData['ad_org_id'] ?? ''),
        'token' => (string) ($resultData['token'] ?? ''),
        'logged_in_at' => time(),
    ];

    if ($apiSessionCookie !== null && $apiSessionCookie !== '') {
        $_SESSION['hr_api_session_cookie'] = $apiSessionCookie;
    } else {
        unset($_SESSION['hr_api_session_cookie']);
    }

    unset($_SESSION['hr_user'], $_SESSION['hr_branches']);
}

function logout_user_session(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => (string) ($params['samesite'] ?? 'Lax'),
            ]
        );
    }

    session_destroy();
}

function require_auth_page(): void
{
    if (!is_logged_in()) {
        send_no_cache_headers();
        header('Location: ' . app_url('login.php'));
        exit;
    }
}

function redirect_if_logged_in(): void
{
    if (is_logged_in()) {
        send_no_cache_headers();
        header('Location: ' . app_url('dashboard.php'));
        exit;
    }
}

function require_auth_api(): array
{
    if (!is_logged_in()) {
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi login telah berakhir. Silakan login kembali.',
        ], 401);
    }

    return $_SESSION['hr_auth'];
}

function get_stored_user_profile(): ?array
{
    return isset($_SESSION['hr_user']) && is_array($_SESSION['hr_user'])
        ? $_SESSION['hr_user']
        : null;
}

function set_stored_user_profile(array $profile): void
{
    $_SESSION['hr_user'] = $profile;
}

function get_stored_branches(): array
{
    return isset($_SESSION['hr_branches']) && is_array($_SESSION['hr_branches'])
        ? $_SESSION['hr_branches']
        : [];
}

function set_stored_branches(array $branches): void
{
    $_SESSION['hr_branches'] = $branches;
}

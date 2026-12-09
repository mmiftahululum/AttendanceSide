<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $body = read_request_body();
    require_csrf_token($body);
} else {
    $token = $_GET['csrf_token'] ?? null;
    if (is_logged_in() && !verify_csrf_token(is_string($token) ? $token : null)) {
        send_no_cache_headers();
        header('Location: ' . app_url('dashboard.php'));
        exit;
    }
}

logout_user_session();
send_no_cache_headers();
header('Location: ' . app_url('login.php'));
exit;

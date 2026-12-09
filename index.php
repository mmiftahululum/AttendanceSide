<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';

send_no_cache_headers();
if (is_logged_in()) {
    header('Location: ' . app_url('dashboard.php'));
    exit;
}

header('Location: ' . app_url('login.php'));
exit;

<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

require_http_method('POST');
$body = read_request_body();
require_csrf_token($body);

logout_user_session();

json_response([
    'success' => true,
    'message' => 'Anda telah keluar dari aplikasi.',
    'redirect' => app_url('login.php'),
]);

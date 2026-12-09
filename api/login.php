<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hr_api.php';

require_http_method('POST');
$body = read_request_body();
require_csrf_token($body);

$username = trim((string) ($body['username'] ?? ''));
$password = (string) ($body['password'] ?? '');

if ($username === '' || $password === '') {
    json_response([
        'success' => false,
        'message' => 'Username dan password wajib diisi.',
    ], 422);
}

$apiResp = hr_login($username, $password);
if (!$apiResp['ok']) {
    $status = ($apiResp['status_code'] ?? 500) >= 500 ? 502 : 401;
    $message = $apiResp['message'] !== ''
        ? $apiResp['message']
        : 'Login gagal. Periksa kembali username dan password Anda.';

    json_response([
        'success' => false,
        'message' => $message,
    ], $status);
}

$resultData = is_array($apiResp['data']) ? $apiResp['data'] : [];
if (isset($resultData[0]) && is_array($resultData[0])) {
    $resultData = $resultData[0];
}

if (empty($resultData['token']) || empty($resultData['ad_user_id'])) {
    json_response([
        'success' => false,
        'message' => 'Respons login dari server HR tidak lengkap.',
    ], 502);
}

login_user_session($resultData, $apiResp['set_cookie'] ?? null);

json_response([
    'success' => true,
    'message' => 'Login berhasil.',
    'user' => [
        'ad_user_id' => (string) $resultData['ad_user_id'],
        'ad_user_name' => (string) ($resultData['ad_user_name'] ?? $username),
        'ad_org_id' => (string) ($resultData['ad_org_id'] ?? ''),
    ],
    'csrf_token' => csrf_token(),
    'redirect' => app_url('dashboard.php'),
]);

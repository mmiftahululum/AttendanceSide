<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hr_api.php';

require_http_method('GET');
$auth = require_auth_api();

$locResp = hr_get_locations($auth['token'], $auth['ad_user_id']);
if (!$locResp['ok']) {
    if (hr_is_unauthorized_response($locResp)) {
        logout_user_session();
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi HR telah kedaluwarsa. Silakan login kembali.',
        ], 401);
    }

    json_response([
        'success' => false,
        'message' => $locResp['message'] !== ''
            ? $locResp['message']
            : 'Gagal memuat daftar lokasi branch.',
    ], ($locResp['status_code'] ?? 500) >= 500 ? 502 : 400);
}

$locations = is_array($locResp['data']) ? $locResp['data'] : [];
$indexed = [];
foreach ($locations as $loc) {
    $indexed[$loc['forca_branch_id']] = $loc;
}
set_stored_branches($indexed);

json_response([
    'success' => true,
    'locations' => $locations,
]);

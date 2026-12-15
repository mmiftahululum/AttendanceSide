<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hr_api.php';

require_http_method('GET');
$auth = require_auth_api();

$userInfoResp = hr_get_user_info($auth['token'], $auth['ad_user_id']);
if (!$userInfoResp['ok']) {
    if (hr_is_unauthorized_response($userInfoResp)) {
        logout_user_session();
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi HR telah kedaluwarsa. Silakan login kembali.',
        ], 401);
    }

    json_response([
        'success' => false,
        'message' => $userInfoResp['message'] !== ''
            ? $userInfoResp['message']
            : 'Gagal memuat informasi pengguna dari server HR.',
    ], ($userInfoResp['status_code'] ?? 500) >= 500 ? 502 : 400);
}

$profile = $userInfoResp['data'];

$todayYmd = date('Y-m-d');
$todayStatus = [
    'status' => 'unknown',
    'label' => 'Status absensi belum tersedia',
    'can_checkin' => false,
    'can_checkout' => false,
    'today_record' => null,
];
$todayHistoryError = '';
$historyRecordsForModel = [];

if ($profile['nik'] !== '') {
    $historyResp = hr_get_attendance_history($auth['token'], $profile['nik'], $todayYmd, $todayYmd, 1, 20);
    if ($historyResp['ok']) {
        $records = $historyResp['data']['records'] ?? [];
        $historyRecordsForModel = $records;
        $todayStatus = hr_determine_today_status($records, $todayYmd, true);

        // Fallback jika API membutuhkan rentang DateFrom < DateTo untuk mengembalikan data hari ini.
        if ($todayStatus['status'] === 'not_checked_in' && $records === []) {
            $yesterdayYmd = date('Y-m-d', strtotime('-1 day'));
            $rangeResp = hr_get_attendance_history($auth['token'], $profile['nik'], $yesterdayYmd, $todayYmd, 1, 20);
            if ($rangeResp['ok']) {
                $rangeRecords = $rangeResp['data']['records'] ?? [];
                $historyRecordsForModel = $rangeRecords;
                $todayStatus = hr_determine_today_status($rangeRecords, $todayYmd, false);
            }
        }
    } elseif (hr_is_unauthorized_response($historyResp)) {
        logout_user_session();
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi HR telah kedaluwarsa. Silakan login kembali.',
        ], 401);
    } else {
        $todayHistoryError = $historyResp['message'] !== ''
            ? $historyResp['message']
            : ('Gagal memuat status absensi hari ini (HTTP ' . ($historyResp['status_code'] ?? '-') . ').');
    }

    // Ambil forca_devicemodel dari getAttendanceHistory (forca_devicemodel_checkin), cek per hari hingga 20 hari terakhir.
    $historyDeviceModel = hr_fetch_devicemodel_from_history($auth['token'], $profile['nik'], $historyRecordsForModel, true);
    $profile['forca_devicemodel'] = $historyDeviceModel;
    $profile['forca_devicemodel_source'] = $historyDeviceModel !== '' ? 'history' : 'manual_required';
} else {
    $profile['forca_devicemodel'] = '';
    $profile['forca_devicemodel_source'] = 'manual_required';
    $todayHistoryError = 'NIK pengguna tidak tersedia pada data profil HR.';
}

set_stored_user_profile($profile);

// Jangan pernah mengirim token ke browser.
$safeProfile = $profile;

json_response([
    'success' => true,
    'profile' => $safeProfile,
    'devicemodel_source' => $profile['forca_devicemodel_source'],
    'today_status' => $todayStatus,
    'today_status_error' => $todayHistoryError,
    'server_time' => date('c'),
    'attendance_dry_run' => (bool) api_config('attendance_dry_run', false),
]);

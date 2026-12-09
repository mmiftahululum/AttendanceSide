<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hr_api.php';

require_http_method('GET');
$auth = require_auth_api();

$profile = get_stored_user_profile();
if ($profile === null || empty($profile['nik'])) {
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
            'message' => 'Gagal memuat profil pengguna untuk mengambil NIK.',
        ], 502);
    }
    $profile = $userInfoResp['data'];
    set_stored_user_profile($profile);
}

$nik = trim((string) ($profile['nik'] ?? ''));
if ($nik === '') {
    json_response([
        'success' => false,
        'message' => 'NIK pengguna tidak tersedia.',
    ], 422);
}

$maxDaysBack = max(1, (int) api_config('history_max_days_back', 3));
$today = new DateTimeImmutable('today');
$minAllowed = $today->modify("-{$maxDaysBack} days");
$todayYmd = $today->format('Y-m-d');
$minAllowedYmd = $minAllowed->format('Y-m-d');

$dateFrom = trim((string) ($_GET['date_from'] ?? $minAllowedYmd));
$dateTo = trim((string) ($_GET['date_to'] ?? $todayYmd));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = min(50, max(1, (int) ($_GET['perpage'] ?? 10)));

$fromObj = DateTimeImmutable::createFromFormat('!Y-m-d', $dateFrom);
$toObj = DateTimeImmutable::createFromFormat('!Y-m-d', $dateTo);

if (!$fromObj || $fromObj->format('Y-m-d') !== $dateFrom || !$toObj || $toObj->format('Y-m-d') !== $dateTo) {
    json_response([
        'success' => false,
        'message' => 'Format tanggal harus YYYY-MM-DD.',
    ], 422);
}

if ($fromObj > $toObj) {
    json_response([
        'success' => false,
        'message' => 'Tanggal awal tidak boleh lebih besar dari tanggal akhir.',
    ], 422);
}

if ($fromObj < $minAllowed || $toObj > $today) {
    json_response([
        'success' => false,
        'message' => "Riwayat absensi dibatasi maksimal {$maxDaysBack} hari kebelakang ({$minAllowedYmd} s/d {$todayYmd}).",
    ], 422);
}

$historyResp = hr_get_attendance_history($auth['token'], $nik, $dateFrom, $dateTo, $page, $perPage);
if (!$historyResp['ok']) {
    if (hr_is_unauthorized_response($historyResp)) {
        logout_user_session();
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi HR telah kedaluwarsa. Silakan login kembali.',
        ], 401);
    }

    json_response([
        'success' => false,
        'message' => $historyResp['message'] !== ''
            ? $historyResp['message']
            : 'Gagal memuat riwayat absensi dari server HR.',
    ], ($historyResp['status_code'] ?? 500) >= 500 ? 502 : 400);
}

$records = $historyResp['data']['records'] ?? [];
$todayStatus = hr_determine_today_status($records, $todayYmd, $dateFrom === $todayYmd && $dateTo === $todayYmd);

json_response([
    'success' => true,
    'records' => $records,
    'pagination' => $historyResp['data']['pagination'] ?? [
        'page' => $page,
        'perpage' => $perPage,
        'total' => count($records),
        'total_pages' => 1,
    ],
    'today_status' => $todayStatus,
    'filters' => [
        'date_from' => $dateFrom,
        'date_to' => $dateTo,
        'min_date' => $minAllowedYmd,
        'max_date' => $todayYmd,
        'max_days_back' => $maxDaysBack,
    ],
]);

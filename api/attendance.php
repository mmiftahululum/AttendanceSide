<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/hr_api.php';

require_http_method('POST');
$auth = require_auth_api();
$body = read_request_body();
require_csrf_token($body);

$status = strtolower(trim((string) ($body['status'] ?? '')));
$branchId = trim((string) ($body['forca_branch_id'] ?? ''));
$latRaw = $body['latitude'] ?? null;
$lonRaw = $body['longitude'] ?? null;
$locationRaw = trim((string) preg_replace('/\s+/', ' ', (string) ($body['forca_location'] ?? '')));
if (strlen($locationRaw) > 255) {
    $locationRaw = substr($locationRaw, 0, 255);
}

if (!in_array($status, ['in', 'out'], true)) {
    json_response([
        'success' => false,
        'message' => 'Status absensi harus bernilai in atau out.',
    ], 422);
}

if ($branchId === '') {
    json_response([
        'success' => false,
        'message' => 'Silakan pilih lokasi branch terlebih dahulu.',
    ], 422);
}

if (!is_numeric($latRaw) || !is_numeric($lonRaw)) {
    json_response([
        'success' => false,
        'message' => 'Koordinat latitude dan longitude tidak valid.',
    ], 422);
}

$latitude = (float) $latRaw;
$longitude = (float) $lonRaw;

if (!is_finite($latitude) || $latitude < -90.0 || $latitude > 90.0) {
    json_response([
        'success' => false,
        'message' => 'Nilai latitude harus berada di antara -90 dan 90.',
    ], 422);
}

if (!is_finite($longitude) || $longitude < -180.0 || $longitude > 180.0) {
    json_response([
        'success' => false,
        'message' => 'Nilai longitude harus berada di antara -180 dan 180.',
    ], 422);
}

// Pastikan profil pengguna (NIK & forca_devicemodel) diambil dari backend/session, bukan dipercaya dari browser.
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
            'message' => 'Gagal memverifikasi data profil pengguna dari server HR.',
        ], 502);
    }
    $profile = $userInfoResp['data'];
    set_stored_user_profile($profile);
}

$nik = trim((string) ($profile['nik'] ?? ''));
$deviceModelSource = (string) ($profile['forca_devicemodel_source'] ?? '');
$deviceModel = $deviceModelSource === 'history'
    ? trim((string) ($profile['forca_devicemodel'] ?? ''))
    : '';
$deviceId = trim((string) ($auth['forca_deviceid'] ?? ''));

if ($nik === '') {
    json_response([
        'success' => false,
        'message' => 'NIK pengguna tidak ditemukan pada profil HR.',
    ], 422);
}

if ($deviceModel === '') {
    $deviceModel = hr_fetch_devicemodel_from_history($auth['token'], $nik);
    if ($deviceModel !== '') {
        $deviceModelSource = 'history';
    }
}

if ($deviceModel === '') {
    $manualDeviceModel = trim((string) preg_replace('/\s+/', ' ', (string) ($body['forca_devicemodel'] ?? '')));
    if (strlen($manualDeviceModel) > 100) {
        $manualDeviceModel = substr($manualDeviceModel, 0, 100);
    }
    $deviceModel = $manualDeviceModel;
    $deviceModelSource = 'manual';
}

if ($deviceModel === '') {
    json_response([
        'success' => false,
        'message' => 'Model perangkat (forca_devicemodel) tidak ditemukan di riwayat 30 hari terakhir. Silakan isi manual di kolom Model Perangkat.',
    ], 422);
}

$profile['forca_devicemodel'] = $deviceModel;
$profile['forca_devicemodel_source'] = $deviceModelSource;
set_stored_user_profile($profile);

// Validasi branch dari daftar branch resmi milik user di session (atau fetch ulang jika belum ada).
$branches = get_stored_branches();
if (!isset($branches[$branchId])) {
    $locResp = hr_get_locations($auth['token'], $auth['ad_user_id']);
    if ($locResp['ok'] && is_array($locResp['data'])) {
        $branches = [];
        foreach ($locResp['data'] as $loc) {
            $branches[$loc['forca_branch_id']] = $loc;
        }
        set_stored_branches($branches);
    }
}

if (!isset($branches[$branchId])) {
    json_response([
        'success' => false,
        'message' => 'Branch yang dipilih tidak ditemukan atau tidak valid untuk akun Anda.',
    ], 422);
}

$selectedBranch = $branches[$branchId];
if ($selectedBranch['latitude'] === null || $selectedBranch['longitude'] === null) {
    json_response([
        'success' => false,
        'message' => 'Koordinat branch tidak tersedia dari API HR.',
    ], 422);
}

// Hitung jarak Haversine secara otoritatif di backend dalam satuan meter.
$distanceMeters = (int) round(haversine_meters(
    $latitude,
    $longitude,
    (float) $selectedBranch['latitude'],
    (float) $selectedBranch['longitude']
));

$maxRadius = (float) ($selectedBranch['forca_distance'] ?? 0);
$isWfh = (bool) ($selectedBranch['iswfh'] ?? false);
if ((bool) api_config('enforce_branch_radius', false) && !$isWfh && $maxRadius > 0 && $distanceMeters > $maxRadius) {
    json_response([
        'success' => false,
        'message' => "Jarak Anda ({$distanceMeters} m) melebihi radius branch ({$maxRadius} m).",
    ], 422);
}

// Verifikasi status absensi hari ini dari API history sebelum transaksi.
$todayYmd = date('Y-m-d');
$historyResp = hr_get_attendance_history($auth['token'], $nik, $todayYmd, $todayYmd, 1, 20);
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
        'message' => 'Gagal memverifikasi status absensi hari ini sebelum mengirim transaksi.',
    ], 502);
}

$historyRecords = $historyResp['data']['records'] ?? [];
$todayStatus = hr_determine_today_status($historyRecords, $todayYmd, true);
if ($todayStatus['status'] === 'not_checked_in' && $historyRecords === []) {
    $yesterdayYmd = date('Y-m-d', strtotime('-1 day'));
    $rangeResp = hr_get_attendance_history($auth['token'], $nik, $yesterdayYmd, $todayYmd, 1, 20);
    if ($rangeResp['ok']) {
        $todayStatus = hr_determine_today_status($rangeResp['data']['records'] ?? [], $todayYmd, false);
    }
}
if ($status === 'in' && !$todayStatus['can_checkin']) {
    json_response([
        'success' => false,
        'message' => 'Anda sudah melakukan check-in hari ini.',
        'today_status' => $todayStatus,
    ], 409);
}

if ($status === 'out' && !$todayStatus['can_checkout']) {
    $msg = $todayStatus['status'] === 'completed'
        ? 'Absensi hari ini sudah selesai (check-in dan check-out tercatat).'
        : 'Anda belum melakukan check-in hari ini sehingga belum dapat check-out.';
    json_response([
        'success' => false,
        'message' => $msg,
        'today_status' => $todayStatus,
    ], 409);
}

$forcaLocation = $locationRaw !== '' ? $locationRaw : (string) $selectedBranch['name'];

$txResp = hr_insert_attendance($auth['token'], [
    'nik' => $nik,
    'status' => $status,
    'latitude' => sprintf('%.6F', $latitude),
    'longitude' => sprintf('%.6F', $longitude),
    'forca_distance' => (string) $distanceMeters,
    'forca_branch_id' => $branchId,
    'branch_name' => $selectedBranch['name'],
    'forca_deviceid' => $deviceId,
    'forca_devicemodel' => $deviceModel,
    'forca_location' => $forcaLocation,
]);

if (!$txResp['ok']) {
    if (hr_is_unauthorized_response($txResp)) {
        logout_user_session();
        json_response([
            'success' => false,
            'code' => 'UNAUTHENTICATED',
            'message' => 'Sesi HR telah kedaluwarsa. Silakan login kembali.',
        ], 401);
    }

    json_response([
        'success' => false,
        'message' => $txResp['message'] !== ''
            ? $txResp['message']
            : 'Transaksi absensi gagal diproses oleh server HR.',
    ], ($txResp['status_code'] ?? 500) >= 500 ? 502 : 400);
}

// Muat ulang status hari ini dari API history setelah transaksi berhasil.
$refreshedStatus = $todayStatus;
if (empty($txResp['dry_run'])) {
    $refreshResp = hr_get_attendance_history($auth['token'], $nik, $todayYmd, $todayYmd, 1, 20);
    if ($refreshResp['ok']) {
        $refreshRecords = $refreshResp['data']['records'] ?? [];
        $refreshedStatus = hr_determine_today_status($refreshRecords, $todayYmd, true);
        if ($refreshedStatus['status'] === 'not_checked_in' && $refreshRecords === []) {
            $yesterdayYmd = date('Y-m-d', strtotime('-1 day'));
            $rangeRefresh = hr_get_attendance_history($auth['token'], $nik, $yesterdayYmd, $todayYmd, 1, 20);
            if ($rangeRefresh['ok']) {
                $refreshedStatus = hr_determine_today_status($rangeRefresh['data']['records'] ?? [], $todayYmd, false);
            }
        }
    }
}

json_response([
    'success' => true,
    'dry_run' => !empty($txResp['dry_run']),
    'message' => $txResp['message'] !== ''
        ? $txResp['message']
        : ($status === 'in' ? 'Check-in berhasil dicatat.' : 'Check-out berhasil dicatat.'),
    'transaction' => $txResp['data'],
    'calculated_distance_meters' => $distanceMeters,
    'today_status' => $refreshedStatus,
]);

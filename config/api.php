<?php
declare(strict_types=1);

return [
    'base_url' => rtrim(getenv('HR_API_BASE_URL') ?: 'https://hr.ptsisi.id/api/ws/', '/') . '/',
    'timeout' => (int) (getenv('HR_API_TIMEOUT') ?: 20),
    'connect_timeout' => 10,

    // Path CA bundle SSL (Mozilla/cURL cacert.pem) agar verifikasi HTTPS tetap ketat meski CA sistem/Laragon lawas.
    'ca_bundle' => getenv('HR_API_CA_BUNDLE') ?: (is_file(__DIR__ . '/cacert.pem') ? __DIR__ . '/cacert.pem' : ''),

    // Header User-Agent wajib dikirim agar server HR tidak mengalami Undefined index: HTTP_USER_AGENT.
    'user_agent' => getenv('HR_API_USER_AGENT') ?: 'Forca-ESS 3.1.20260901',

    // Set cookie session_id melalui environment variable jika API mewajibkannya.
    // Jangan pernah menanam nilai kredensial/cookie secara permanen di source code.
    'session_cookie' => getenv('HR_API_SESSION_COOKIE') ?: '',

    // Nama parameter user ID pada endpoint getLocation.
    // Nilai default 'ad_user_id'; ubah ke 'ad_user_id ' jika API mewajibkan spasi di akhir.
    'location_user_id_param' => getenv('HR_LOCATION_USER_ID_PARAM') ?: 'ad_user_id',
    // Jika true, coba ulang otomatis dengan 'ad_user_id ' bila 'ad_user_id' ditolak karena parameter hilang.
    'location_user_id_space_fallback' => true,

    // Format tanggal untuk parameter DateFrom dan DateTo pada getAttendanceHistory.
    'history_date_format' => getenv('HR_HISTORY_DATE_FORMAT') ?: 'Y-m-d',
    // Batas maksimal riwayat ke belakang sesuai kebutuhan MVP (3 hari).
    'history_max_days_back' => 3,

    // Rentang hari ke belakang pada getAttendanceHistory untuk mencari forca_devicemodel_checkin.
    'devicemodel_history_days_back' => 30,

    // Daftar kandidat field pada respons getUserInfo untuk mengambil forca_devicemodel.
    'devicemodel_fields' => [
        'forca_devicemodel',
        'devicemodel',
        'device_model',
        'forca_device_model',
        'model',
    ],

    // Mode dry-run/simulasi untuk insertAttendance agar testing tidak mengirim absensi nyata ke server HR.
    // Set environment variable ATTENDANCE_DRY_RUN=1 untuk mengaktifkan mode simulasi.
    'attendance_dry_run' => getenv('ATTENDANCE_DRY_RUN') === '1',

    // Jika true, backend menolak check-in/check-out di luar radius forca_distance (kecuali branch iswfh).
    // Jika false, jarak tetap dihitung dan dikirim ke API HR agar server HR yang memvalidasi toleransi.
    'enforce_branch_radius' => getenv('ATTENDANCE_ENFORCE_RADIUS') === '1',
];

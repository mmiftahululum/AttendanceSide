<?php
declare(strict_types=1);

function hr_redact_log_data($value)
{
    $sensitiveKeys = [
        'password',
        'token',
        'forca_token',
        'forca-token',
        'session_id',
        'csrf_token',
        'mifpro-token',
        'access_token',
        'refresh_token',
    ];

    if (!is_array($value)) {
        return $value;
    }

    $sanitized = [];
    foreach ($value as $k => $v) {
        if (is_string($k) && in_array(strtolower($k), $sensitiveKeys, true)) {
            $sanitized[$k] = '***REDACTED***';
            continue;
        }
        $sanitized[$k] = is_array($v) ? hr_redact_log_data($v) : $v;
    }
    return $sanitized;
}

function hr_send_api_log(string $apiUrl, array $requestData, $responseData): void
{
    if (!function_exists('curl_init')) {
        return;
    }

    $logCfg = api_config('api_log', []);
    if (!is_array($logCfg) || empty($logCfg['enabled'])) {
        return;
    }

    $logUrl = trim((string) ($logCfg['url'] ?? ''));
    $logToken = trim((string) ($logCfg['token'] ?? ''));
    if ($logUrl === '' || $logToken === '') {
        return;
    }

    $safeRequest = hr_redact_log_data($requestData);
    $safeResponse = is_array($responseData) ? hr_redact_log_data($responseData) : $responseData;

    $postData = [
        'api_url' => $apiUrl,
        'request' => json_encode($safeRequest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'response' => is_string($safeResponse)
            ? $safeResponse
            : json_encode($safeResponse, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ];

    $ch = curl_init($logUrl);
    if ($ch === false) {
        return;
    }

    $curlOptions = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($postData),
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'mifpro-token: ' . $logToken,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => max(1, (int) ($logCfg['connect_timeout'] ?? 3)),
        CURLOPT_TIMEOUT => max(1, (int) ($logCfg['timeout'] ?? 5)),
        CURLOPT_USERAGENT => (string) api_config('user_agent', 'Forca-ESS 3.1.20260901'),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    $caBundle = (string) api_config('ca_bundle', '');
    if ($caBundle !== '' && is_file($caBundle)) {
        $curlOptions[CURLOPT_CAINFO] = $caBundle;
    }

    curl_setopt_array($ch, $curlOptions);

    curl_exec($ch);
    curl_close($ch);
}

/**
 * Mengirim request POST form-urlencoded ke API HR dengan PHP cURL.
 */
function hr_api_post(string $endpoint, array $formData, ?string $token = null): array
{
    if (!function_exists('curl_init')) {
        return [
            'ok' => false,
            'status_code' => 500,
            'codestatus' => 'E',
            'message' => 'Ekstensi PHP cURL belum aktif di server.',
            'data' => null,
            'raw' => null,
            'set_cookie' => null,
        ];
    }

    $baseUrl = (string) api_config('base_url', 'https://hr.ptsisi.id/api/ws/');
    $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

    $headers = [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
    ];

    if ($token !== null && $token !== '') {
        $headers[] = 'Forca-Token: ' . $token;
    }

    $sessionCookie = (string) ($_SESSION['hr_api_session_cookie'] ?? api_config('session_cookie', ''));
    if ($sessionCookie !== '') {
        $headers[] = 'Cookie: session_id=' . $sessionCookie;
    }

    $responseHeaders = [];
    $curlOptions = [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($formData, '', '&', PHP_QUERY_RFC3986),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => (int) api_config('timeout', 20),
        CURLOPT_CONNECTTIMEOUT => (int) api_config('connect_timeout', 10),
        CURLOPT_USERAGENT => (string) api_config('user_agent', 'Flutter'),
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
            $len = strlen($headerLine);
            $parts = explode(':', $headerLine, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                $responseHeaders[$name][] = trim($parts[1]);
            }
            return $len;
        },
    ];

    $caBundle = (string) api_config('ca_bundle', '');
    if ($caBundle !== '' && is_file($caBundle)) {
        $curlOptions[CURLOPT_CAINFO] = $caBundle;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, $curlOptions);

    $body = curl_exec($ch);
    $curlErrNo = curl_errno($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false || $curlErrNo !== 0) {
        $safeMessage = $curlErrNo === 60
            ? 'Verifikasi sertifikat SSL server HR gagal. Periksa pembaruan CA bundle pada konfigurasi server.'
            : 'Gagal terhubung ke server HR. Periksa koneksi server atau coba lagi.';

        hr_send_api_log($url, $formData, [
            'http_code' => $httpCode,
            'curl_errno' => $curlErrNo,
            'error' => $curlErr !== '' ? $curlErr : $safeMessage,
        ]);

        return [
            'ok' => false,
            'status_code' => 502,
            'codestatus' => 'E',
            'message' => $safeMessage,
            'detail' => $curlErr !== '' ? 'cURL error #' . $curlErrNo : 'Connection error',
            'data' => null,
            'raw' => null,
            'set_cookie' => null,
        ];
    }

    $decoded = json_decode($body, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        hr_send_api_log($url, $formData, [
            'http_code' => $httpCode,
            'error' => 'Invalid JSON response',
            'raw_body' => substr((string) $body, 0, 2000),
        ]);

        return [
            'ok' => false,
            'status_code' => $httpCode >= 400 ? $httpCode : 502,
            'codestatus' => 'E',
            'message' => 'Respons dari server HR tidak valid.',
            'data' => null,
            'raw' => null,
            'set_cookie' => null,
        ];
    }

    hr_send_api_log($url, $formData, $decoded);

    $extractedCookie = hr_extract_session_id_cookie($responseHeaders['set-cookie'] ?? []);
    $codeStatus = strtoupper((string) ($decoded['codestatus'] ?? $decoded['status'] ?? ''));
    $apiMessage = hr_extract_api_message($decoded);
    $isSuccess = $httpCode >= 200 && $httpCode < 300 && $codeStatus === 'S';

    return [
        'ok' => $isSuccess,
        'status_code' => $httpCode > 0 ? $httpCode : ($isSuccess ? 200 : 400),
        'codestatus' => $codeStatus,
        'message' => $apiMessage,
        'data' => $decoded['resultdata'] ?? ($decoded['data'] ?? null),
        'raw' => $decoded,
        'set_cookie' => $extractedCookie,
    ];
}

function hr_extract_session_id_cookie(array $setCookieHeaders): ?string
{
    foreach ($setCookieHeaders as $header) {
        if (preg_match('/(?:^|;\s*)session_id=([^;]+)/i', $header, $matches)) {
            $value = trim($matches[1]);
            if ($value !== '') {
                return $value;
            }
        }
    }
    return null;
}

function hr_extract_api_message(array $decoded): string
{
    foreach (['message', 'msg', 'error_message', 'errormessage', 'status_message'] as $key) {
        if (!empty($decoded[$key]) && is_string($decoded[$key])) {
            return trim($decoded[$key]);
        }
    }
    if (!empty($decoded['resultdata']) && is_string($decoded['resultdata'])) {
        return trim($decoded['resultdata']);
    }
    return '';
}

function hr_is_unauthorized_response(array $response): bool
{
    if (($response['status_code'] ?? 0) === 401) {
        return true;
    }
    $msg = strtolower((string) ($response['message'] ?? ''));
    return str_contains_compat($msg, 'token') && (
        str_contains_compat($msg, 'expired')
        || str_contains_compat($msg, 'invalid')
        || str_contains_compat($msg, 'unauthorized')
    );
}

function hr_login(string $username, string $password): array
{
    return hr_api_post('authentication/v1/login', [
        'username' => $username,
        'password' => $password,
    ]);
}

function hr_resolve_devicemodel(array $userInfo): string
{
    $candidates = api_config('devicemodel_fields', [
        'forca_devicemodel',
        'devicemodel',
        'device_model',
        'forca_device_model',
        'model',
    ]);

    $normalized = [];
    foreach ($userInfo as $k => $v) {
        if (is_string($k)) {
            $normalized[strtolower($k)] = $v;
        }
        if (is_array($v)) {
            foreach ($v as $subK => $subV) {
                if (is_string($subK) && !isset($normalized[strtolower($subK)])) {
                    $normalized[strtolower($subK)] = $subV;
                }
            }
        }
    }

    foreach ($candidates as $field) {
        $key = strtolower((string) $field);
        if (isset($normalized[$key]) && is_scalar($normalized[$key])) {
            $val = trim((string) $normalized[$key]);
            if ($val !== '') {
                return $val;
            }
        }
    }

    return '';
}

function hr_get_user_info(string $token, string $adUserId): array
{
    $resp = hr_api_post('transaction/v1/getUserInfo', [
        'ad_user_id' => $adUserId,
    ], $token);

    if (!$resp['ok']) {
        return $resp;
    }

    $data = $resp['data'];
    if (is_array($data) && isset($data[0]) && is_array($data[0])) {
        $data = $data[0];
    }
    if (!is_array($data)) {
        return [
            'ok' => false,
            'status_code' => 502,
            'codestatus' => 'E',
            'message' => 'Data profil pengguna tidak ditemukan pada respons server HR.',
            'data' => null,
            'raw' => $resp['raw'],
        ];
    }

    $profile = [
        'employee_id' => (string) ($data['employee_id'] ?? ''),
        'company_id' => (string) ($data['company_id'] ?? ''),
        'department_id' => (string) ($data['department_id'] ?? ''),
        'job_id' => (string) ($data['job_id'] ?? ''),
        'image' => (string) ($data['image'] ?? ''),
        'nik' => (string) ($data['nik'] ?? $data['NIK'] ?? ''),
        'name' => (string) ($data['name'] ?? ''),
        'email' => (string) ($data['email'] ?? ''),
        'phone' => (string) ($data['phone'] ?? ''),
        'greetings_text' => (string) ($data['greetings_text'] ?? ''),
        'greetings_date' => (string) ($data['greetings_date'] ?? ''),
        'greetings_icon' => (string) ($data['greetings_icon'] ?? ''),
        'ess_version' => (string) ($data['ess_version'] ?? ''),
        'forca_devicemodel' => hr_resolve_devicemodel($data),
    ];

    $resp['data'] = $profile;
    return $resp;
}

function hr_normalize_bool($value): bool
{
    if (is_bool($value)) {
        return $value;
    }
    if (is_numeric($value)) {
        return (int) $value === 1;
    }
    $str = strtoupper(trim((string) $value));
    return in_array($str, ['Y', 'YES', 'TRUE', '1', 'T'], true);
}

function hr_get_locations(string $token, string $adUserId): array
{
    $paramName = (string) api_config('location_user_id_param', 'ad_user_id');
    $resp = hr_api_post('transaction/v1/getLocation', [
        $paramName => $adUserId,
    ], $token);

    if (
        !$resp['ok']
        && $paramName === 'ad_user_id'
        && (bool) api_config('location_user_id_space_fallback', true)
    ) {
        $msg = strtolower((string) ($resp['message'] ?? ''));
        if (str_contains_compat($msg, 'ad_user_id') || str_contains_compat($msg, 'required') || str_contains_compat($msg, 'empty')) {
            $retry = hr_api_post('transaction/v1/getLocation', [
                'ad_user_id ' => $adUserId,
            ], $token);
            if ($retry['ok']) {
                $resp = $retry;
            }
        }
    }

    if (!$resp['ok']) {
        return $resp;
    }

    $rawList = $resp['data'];
    if (!is_array($rawList)) {
        $rawList = [];
    } elseif (isset($rawList['data']) && is_array($rawList['data'])) {
        $rawList = $rawList['data'];
    } elseif (isset($rawList['forca_branch_id'])) {
        $rawList = [$rawList];
    }

    $locations = [];
    foreach ($rawList as $item) {
        if (!is_array($item)) {
            continue;
        }
        $branchId = (string) ($item['forca_branch_id'] ?? '');
        if ($branchId === '') {
            continue;
        }
        $locations[] = [
            'forca_branch_id' => $branchId,
            'name' => (string) ($item['name'] ?? ('Branch ' . $branchId)),
            'latitude' => is_numeric($item['latitude'] ?? null) ? (float) $item['latitude'] : null,
            'longitude' => is_numeric($item['longitude'] ?? null) ? (float) $item['longitude'] : null,
            'forca_distance' => is_numeric($item['forca_distance'] ?? null) ? (float) $item['forca_distance'] : 0.0,
            'isusefacedetection' => hr_normalize_bool($item['isusefacedetection'] ?? false),
            'iswfh' => hr_normalize_bool($item['iswfh'] ?? false),
        ];
    }

    $resp['data'] = $locations;
    return $resp;
}

function hr_is_list_array(array $arr): bool
{
    if ($arr === []) {
        return true;
    }
    return array_keys($arr) === range(0, count($arr) - 1);
}

function hr_extract_history_records(array $resultData, array $raw, array &$metaSource): array
{
    if (hr_is_list_array($resultData)) {
        return $resultData;
    }

    foreach (['data', 'rows', 'list', 'records', 'items', 'attendance', 'history', 'result'] as $listKey) {
        if (isset($resultData[$listKey]) && is_array($resultData[$listKey])) {
            $metaSource = array_merge($raw, $resultData);
            return $resultData[$listKey];
        }
    }

    if (isset($resultData['datedoc_checkin']) || isset($resultData['datedoc_checkout'])) {
        return [$resultData];
    }

    foreach ($resultData as $val) {
        if (is_array($val) && hr_is_list_array($val) && (empty($val) || is_array($val[0]))) {
            $metaSource = array_merge($raw, $resultData);
            return $val;
        }
    }

    return [];
}

function hr_get_attendance_history(
    string $token,
    string $nik,
    string $dateFromYmd,
    string $dateToYmd,
    int $page = 1,
    int $perPage = 10
): array {
    $dateFormat = (string) api_config('history_date_format', 'Y-m-d');
    $fromDt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateFromYmd);
    $toDt = DateTimeImmutable::createFromFormat('!Y-m-d', $dateToYmd);

    $formattedFrom = $fromDt ? $fromDt->format($dateFormat) : $dateFromYmd;
    $formattedTo = $toDt ? $toDt->format($dateFormat) : $dateToYmd;

    $resp = hr_api_post('transaction/v1/getAttendanceHistory', [
        'page' => max(1, $page),
        'NIK' => $nik,
        'DateFrom' => $formattedFrom,
        'DateTo' => $formattedTo,
        'perpage' => max(1, $perPage),
    ], $token);

    if (!$resp['ok']) {
        return $resp;
    }

    $raw = is_array($resp['raw']) ? $resp['raw'] : [];
    $resultData = $resp['data'];
    $recordsRaw = [];
    $metaSource = $raw;

    if (is_array($resultData)) {
        $recordsRaw = hr_extract_history_records($resultData, $raw, $metaSource);
    }

    $records = [];
    foreach ($recordsRaw as $row) {
        if (!is_array($row)) {
            continue;
        }
        $records[] = [
            'forca_attendance_id' => (string) ($row['forca_attendance_id'] ?? ''),
            'datedoc_checkin' => trim((string) ($row['datedoc_checkin'] ?? '')),
            'datedoc_checkout' => trim((string) ($row['datedoc_checkout'] ?? '')),
            'branch_checkin_name' => (string) ($row['branch_checkin_name'] ?? $row['branch_checkin'] ?? ''),
            'branch_checkout_name' => (string) ($row['branch_checkout_name'] ?? $row['branch_checkout'] ?? ''),
            'latitude_checkin' => $row['latitude_checkin'] ?? '',
            'longitude_checkin' => $row['longitude_checkin'] ?? '',
            'latitude_checkout' => $row['latitude_checkout'] ?? '',
            'longitude_checkout' => $row['longitude_checkout'] ?? '',
            'forca_distance_checkin' => $row['forca_distance_checkin'] ?? '',
            'forca_distance_checkout' => $row['forca_distance_checkout'] ?? '',
            'forca_devicemodel_checkin' => trim((string) ($row['forca_devicemodel_checkin'] ?? '')),
            'forca_devicemodel_checkout' => trim((string) ($row['forca_devicemodel_checkout'] ?? '')),
            'state' => (string) ($row['state'] ?? ''),
            'state_in' => (string) ($row['state_in'] ?? ''),
            'state_out' => (string) ($row['state_out'] ?? ''),
        ];
    }

    if (isset($raw['pagination']) && is_array($raw['pagination'])) {
        $metaSource = array_merge($metaSource, $raw['pagination']);
    }
    if (is_array($resultData) && isset($resultData['pagination']) && is_array($resultData['pagination'])) {
        $metaSource = array_merge($metaSource, $resultData['pagination']);
    }

    $currentPage = (int) ($metaSource['current_page'] ?? $metaSource['page'] ?? $page);
    $actualPerPage = (int) ($metaSource['per_page'] ?? $metaSource['perpage'] ?? $perPage);
    $totalItems = (int) ($metaSource['totaldata'] ?? $metaSource['total'] ?? $metaSource['total_data'] ?? $metaSource['total_records'] ?? count($records));
    $totalPages = (int) ($metaSource['total_page'] ?? $metaSource['last_page'] ?? $metaSource['total_pages'] ?? ($actualPerPage > 0 ? (int) ceil($totalItems / $actualPerPage) : 1));
    if ($totalPages < 1) {
        $totalPages = 1;
    }

    $resp['data'] = [
        'records' => $records,
        'pagination' => [
            'page' => max(1, $currentPage),
            'perpage' => max(1, $actualPerPage),
            'total' => max(0, $totalItems),
            'total_pages' => $totalPages,
        ],
    ];

    return $resp;
}

function hr_is_non_empty_doc_value(string $value): bool
{
    $trimmed = trim($value);
    return $trimmed !== '' && $trimmed !== '-' && strtolower($trimmed) !== 'null';
}

function hr_matches_date_if_present(string $value, string $targetYmd, bool $allowTimeOnly = true): bool
{
    if (!hr_is_non_empty_doc_value($value)) {
        return false;
    }
    if (preg_match('/(\d{4})[-\/](\d{2})[-\/](\d{2})/', $value, $m)) {
        return "{$m[1]}-{$m[2]}-{$m[3]}" === $targetYmd;
    }
    if (preg_match('/(\d{2})[-\/](\d{2})[-\/](\d{4})/', $value, $m)) {
        return "{$m[3]}-{$m[2]}-{$m[1]}" === $targetYmd;
    }
    if (preg_match('/[A-Za-z]{3,}/', $value)) {
        $ts = strtotime($value);
        if ($ts !== false) {
            return date('Y-m-d', $ts) === $targetYmd;
        }
    }
    return $allowTimeOnly;
}

function hr_determine_today_status(array $records, string $todayYmd, bool $allowTimeOnly = true): array
{
    foreach ($records as $record) {
        $checkin = (string) ($record['datedoc_checkin'] ?? '');
        $checkout = (string) ($record['datedoc_checkout'] ?? '');

        // Abaikan record dengan datedoc_checkin kosong sesuai aturan API pada task.md.
        if (!hr_is_non_empty_doc_value($checkin)) {
            continue;
        }
        if (!hr_matches_date_if_present($checkin, $todayYmd, $allowTimeOnly)) {
            continue;
        }

        if (hr_is_non_empty_doc_value($checkout)) {
            return [
                'status' => 'completed',
                'label' => 'Absensi Hari Ini Selesai',
                'can_checkin' => false,
                'can_checkout' => false,
                'today_record' => $record,
            ];
        }

        return [
            'status' => 'checked_in',
            'label' => 'Sudah Check-in (Menunggu Check-out)',
            'can_checkin' => false,
            'can_checkout' => true,
            'today_record' => $record,
        ];
    }

    return [
        'status' => 'not_checked_in',
        'label' => 'Belum Check-in',
        'can_checkin' => true,
        'can_checkout' => false,
        'today_record' => null,
    ];
}

function hr_extract_devicemodel_checkin(array $records): string
{
    foreach ($records as $row) {
        if (!is_array($row)) {
            continue;
        }
        $val = trim((string) ($row['forca_devicemodel_checkin'] ?? ''));
        if ($val !== '' && strtolower($val) !== 'null') {
            return $val;
        }
    }
    return '';
}

function hr_fetch_devicemodel_from_history(string $token, string $nik, array $alreadyFetchedRecords = [], bool $todayAlreadyChecked = false): string
{
    $found = hr_extract_devicemodel_checkin($alreadyFetchedRecords);
    if ($found !== '') {
        return $found;
    }

    if ($nik === '') {
        return '';
    }

    $daysBack = max(1, (int) api_config('devicemodel_history_days_back', 20));
    $startDay = $todayAlreadyChecked ? 1 : 0;

    for ($daysAgo = $startDay; $daysAgo <= $daysBack; $daysAgo++) {
        $targetYmd = date('Y-m-d', strtotime("-{$daysAgo} days"));
        $resp = hr_get_attendance_history($token, $nik, $targetYmd, $targetYmd, 1, 20);
        if (!$resp['ok']) {
            continue;
        }

        $records = $resp['data']['records'] ?? [];
        $found = hr_extract_devicemodel_checkin($records);
        if ($found !== '') {
            return $found;
        }
    }

    return '';
}

function hr_insert_attendance(string $token, array $payload): array
{
    if ((bool) api_config('attendance_dry_run', false)) {
        $nowStr = date('Y-m-d H:i:s');
        $status = (string) ($payload['status'] ?? 'in');
        $dryRunResp = [
            'ok' => true,
            'status_code' => 200,
            'codestatus' => 'S',
            'message' => '[DRY-RUN] Simulasi transaksi absensi berhasil (tidak dikirim ke API live).',
            'dry_run' => true,
            'data' => [
                'forca_attendance_id' => 'DRYRUN-' . date('YmdHis'),
                'check_in' => $status === 'in' ? $nowStr : '',
                'check_out' => $status === 'out' ? $nowStr : '',
                'branch_checkin' => $status === 'in' ? (string) ($payload['branch_name'] ?? $payload['forca_branch_id'] ?? '') : '',
                'branch_checkout' => $status === 'out' ? (string) ($payload['branch_name'] ?? $payload['forca_branch_id'] ?? '') : '',
                'state' => $status === 'in' ? 'Checked In' : 'Checked Out',
                'state_in' => $status === 'in' ? 'Present' : '',
                'state_out' => $status === 'out' ? 'Done' : '',
            ],
        ];
        $baseUrl = rtrim((string) api_config('base_url', 'https://hr.ptsisi.id/api/ws/'), '/');
        hr_send_api_log($baseUrl . '/transaction/v1/insertAttendance?dry_run=1', $payload, $dryRunResp);
        return $dryRunResp;
    }

    $apiPayload = [
        'nik' => (string) $payload['nik'],
        'status' => (string) $payload['status'],
        'latitude' => (string) $payload['latitude'],
        'longitude' => (string) $payload['longitude'],
        'forca_distance' => (string) $payload['forca_distance'],
        'forca_branch_id' => (string) $payload['forca_branch_id'],
        'forca_deviceid' => (string) $payload['forca_deviceid'],
        'forca_devicemodel' => (string) $payload['forca_devicemodel'],
        'forca_location' => (string) ($payload['forca_location'] ?? ''),
    ];

    $resp = hr_api_post('transaction/v1/insertAttendance', $apiPayload, $token);
    if (!$resp['ok']) {
        return $resp;
    }

    $data = is_array($resp['data']) ? $resp['data'] : [];
    if (isset($data[0]) && is_array($data[0])) {
        $data = $data[0];
    }

    $resp['dry_run'] = false;
    $resp['data'] = [
        'forca_attendance_id' => (string) ($data['forca_attendance_id'] ?? ''),
        'check_in' => (string) ($data['check_in'] ?? ''),
        'check_out' => (string) ($data['check_out'] ?? ''),
        'branch_checkin' => (string) ($data['branch_checkin'] ?? ''),
        'branch_checkout' => (string) ($data['branch_checkout'] ?? ''),
        'state' => (string) ($data['state'] ?? ''),
        'state_in' => (string) ($data['state_in'] ?? ''),
        'state_out' => (string) ($data['state_out'] ?? ''),
    ];

    return $resp;
}

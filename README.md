# HackAttend — Aplikasi Absensi Sederhana (PHP Native + Vue 3 + PWA)

Aplikasi absensi berbasis **PHP Native** (backend proxy cURL), **Vue.js 3** (CDN), **Leaflet Pin Maps**, dan **Progressive Web App (PWA)** yang terintegrasi dengan API HR (`https://hr.ptsisi.id/api/ws/`).

## Struktur Folder

```text
hackattend/
├── index.php
├── login.php
├── dashboard.php
├── history.php
├── logout.php
├── manifest.json
├── service-worker.js
├── offline.html
├── .htaccess
├── api/
│   ├── login.php
│   ├── logout.php
│   ├── dashboard.php
│   ├── locations.php
│   ├── attendance.php
│   └── attendance-history.php
├── config/
│   ├── app.php
│   ├── api.php
│   └── .htaccess
├── includes/
│   ├── bootstrap.php
│   ├── auth.php
│   ├── hr_api.php
│   ├── layout.php
│   └── .htaccess
└── assets/
    ├── css/app.css
    ├── js/
    │   ├── app.js
    │   └── components/
    │       ├── login-app.js
    │       ├── dashboard-app.js
    │       └── history-app.js
    └── icons/
        ├── icon-192.png
        ├── icon-512.png
        ├── icon-192.svg
        └── icon-512.svg
```

## Fitur Utama

1. **Autentikasi Aman**:
   - Login ke `/authentication/v1/login` via backend PHP (`POST /api/login.php`).
   - Token `Forca-Token` dan identitas minimum disimpan hanya di PHP session server-side, tidak pernah dikirim ke browser.
   - Regenerasi session ID saat login, cookie `HttpOnly` & `SameSite=Lax` (`Secure` otomatis saat HTTPS), serta proteksi CSRF token untuk endpoint `POST`.
2. **Dashboard Profil & Status Hari Ini**:
   - Mengambil data `getUserInfo` dan status `getAttendanceHistory` hari ini melalui `GET /api/dashboard.php`.
   - Record dengan `datedoc_checkin` kosong diabaikan saat menentukan status aktif hari ini.
3. **Lokasi Branch, GPS Perangkat, & Pin Maps**:
   - Daftar branch diambil dari `getLocation`.
   - Mendukung pengambilan koordinat GPS perangkat (`Ambil Lokasi Saya`) dan penyesuaian titik lokasi via **Pin Maps interaktif** (Leaflet).
   - Jarak (`forca_distance`) dihitung dengan formula **Haversine** dalam satuan **meter**, baik sebagai pratinjau di frontend maupun perhitungan otoritatif di backend.
4. **Check-in & Check-out**:
   - Tombol mengikuti status hari ini (`Belum Check-in` -> Check-in, `Sudah Check-in` -> Check-out, `Selesai` -> nonaktif).
   - `forca_devicemodel` diambil otomatis dari `forca_devicemodel_checkin` pada respons `getAttendanceHistory` dengan pengecekan per hari mundur hingga 20 hari terakhir; jika tidak tersedia, pengguna diminta mengisi manual pada field Model Perangkat (tidak pernah memakai User-Agent browser).
   - Tersedia mode simulasi (`ATTENDANCE_DRY_RUN=1`) untuk pengujian tanpa mengirim data ke API HR live.
5. **Riwayat Absensi (Default 7 Hari Terakhir)**:
   - Default filter menampilkan 7 hari terakhir dan pengguna bebas memilih tanggal lebih lama dengan dukungan pagination.
6. **PWA & Mode Offline**:
   - `manifest.json` dan `service-worker.js` hanya melakukan cache pada aset statis (tidak pernah menyimpan respons API/login/profil/absensi).
   - Menampilkan pesan *"Koneksi internet diperlukan untuk absensi"* saat offline.

## Konfigurasi Opsional (Environment Variables)

Dapat diatur melalui web server / environment variable (lihat `config/api.php` dan `config/app.php`):

| Variable | Default | Keterangan |
|---|---|---|
| `HR_API_BASE_URL` | `https://hr.ptsisi.id/api/ws/` | Base URL API HR |
| `HR_API_CA_BUNDLE` | `config/cacert.pem` | Path CA bundle SSL untuk verifikasi HTTPS cURL |
| `HR_API_SESSION_COOKIE` | *(kosong)* | Nilai cookie `session_id` jika diwajibkan API |
| `HR_LOCATION_USER_ID_PARAM` | `ad_user_id` | Ubah ke `ad_user_id ` bila API mewajibkan spasi |
| `HR_HISTORY_DATE_FORMAT` | `Y-m-d` | Format parameter `DateFrom` & `DateTo` |
| `ATTENDANCE_DRY_RUN` | `0` | Set `1` untuk simulasi `insertAttendance` tanpa hit API live |
| `ATTENDANCE_ENFORCE_RADIUS` | `0` | Set `1` untuk menolak absensi di luar radius `forca_distance` di backend |
| `API_LOG_ENABLED` | `0` *(atau `config/local.php`)* | Set `1` untuk mencatat seluruh call API HR ke log API |
| `API_LOG_URL` | `http://localhost/private_logApi/log.php` | URL endpoint penerima log API |
| `API_LOG_TOKEN` | *(dari `config/local.php`)* | Nilai header `mifpro-token` untuk autentikasi log API |
| `APP_BASE_PATH` | *(auto)* | Override base path aplikasi jika diperlukan |

## Menjalankan Aplikasi

1. Pastikan PHP (dengan ekstensi `curl` dan `json` aktif) berjalan melalui web server (Apache/Laragon/Nginx) atau PHP built-in server:
   ```bash
   php -S localhost:8000
   ```
2. Untuk instalasi PWA penuh dan Geolocation pada perangkat mobile/Android, sajikan aplikasi melalui **HTTPS**. (`http://localhost` didukung untuk pengembangan lokal.)

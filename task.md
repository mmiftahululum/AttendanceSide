# Task: Aplikasi Absensi Sederhana (PHP Native + Vue + PWA)

## 1. Tujuan

Membangun aplikasi absensi sederhana yang dapat diakses melalui browser dan dapat dipasang sebagai PWA (Progressive Web App).

Aplikasi menyediakan:
- Login menggunakan akun API HR.
- Dashboard profil pengguna.
- Pemilihan lokasi/branch absensi.
- Pengambilan koordinat GPS perangkat.
- Check-in dan check-out.
- Riwayat absensi.

## 2. Teknologi dan batasan

### Backend
- PHP Native (tanpa Laravel/CodeIgniter/framework).
- PHP cURL untuk komunikasi ke API HR.
- Session PHP untuk mengelola sesi login aplikasi.
- Tidak perlu database untuk MVP, kecuali nantinya diperlukan untuk audit/log aplikasi.

### Frontend
- Vue.js untuk antarmuka.
- HTML, CSS, dan JavaScript.
- Vue dapat dimuat melalui CDN agar tidak memerlukan proses build pada tahap awal.
- Responsive untuk desktop dan perangkat mobile.

### PWA
- `manifest.json`.
- `service-worker.js`.
- HTTPS wajib agar fitur instalasi PWA dan Geolocation dapat digunakan.
- Cache hanya untuk aset statis aplikasi. Jangan cache respons login, token, profil sensitif, atau transaksi absensi.

## 3. Arsitektur

Browser/PWA (Vue)
    |
    | same-origin request ke endpoint aplikasi
    v
PHP Native (backend/proxy)
    |
    | HTTPS + cURL
    v
https://hr.ptsisi.id/api/ws/

Semua komunikasi ke API HR dilakukan oleh PHP, bukan langsung dari Vue/browser. Dengan demikian token dan detail autentikasi tidak perlu dikirim atau disimpan di JavaScript.

Endpoint PHP internal yang disiapkan:
- `POST /api/login.php`
- `POST /api/logout.php`
- `GET /api/dashboard.php`
- `GET /api/locations.php`
- `POST /api/attendance.php`
- `GET /api/attendance-history.php`

Sesuaikan routing dengan struktur hosting yang digunakan. Endpoint internal di atas adalah endpoint aplikasi sendiri, bukan endpoint API HR.

## 4. Integrasi API HR

Base URL:
`https://hr.ptsisi.id/api/ws/`

Seluruh request API HR menggunakan:
- `Content-Type: application/x-www-form-urlencoded`
- Header `Forca-Token` untuk endpoint yang membutuhkan autentikasi token.
- Cookie `session_id` hanya jika memang diwajibkan oleh API. Nilainya harus disimpan di konfigurasi server dan tidak ditanam permanen di source code.

### 4.1 Login

API:
`POST /authentication/v1/login`

Form data:
- `username`
- `password`

Alur:
1. Pengguna mengisi username dan password.
2. Vue mengirim data ke `POST /api/login.php`.
3. PHP memanggil API login HR menggunakan cURL.
4. Jika `codestatus` bernilai `S` dan `resultdata` tersedia, simpan data minimum yang diperlukan ke PHP session:
   - `ad_user_id`
   - `ad_user_name`
   - `forca_deviceid`
   - `ad_org_id`
   - `token`
5. Jangan mengirim token ke browser.
6. Kembalikan status login dan informasi aman yang diperlukan UI.
7. Arahkan pengguna ke dashboard.

Validasi:
- Jika kredensial kosong, tolak sebelum memanggil API.
- Jika API gagal atau respons tidak sesuai, tampilkan pesan yang aman dan mudah dipahami.
- Jangan pernah mencatat password atau token ke log.

### 4.2 Informasi pengguna

API:
`POST /transaction/v1/getUserInfo`

Header:
- `Forca-Token: <token dari session>`

Form data:
- `ad_user_id`

Informasi yang digunakan pada dashboard:
- `employee_id`
- `company_id`
- `department_id`
- `job_id`
- `image`
- `nik`
- `name`
- `email`
- `phone`
- `greetings_text`
- `greetings_date`
- `greetings_icon`
- `ess_version`

Implementasi:
1. Dashboard memanggil endpoint internal `GET /api/dashboard.php`.
2. PHP mengambil token dan `ad_user_id` dari session.
3. PHP memanggil `getUserInfo`.
4. PHP mengembalikan data profil yang diperlukan ke Vue.
5. Tampilkan foto, nama, NIK, email, perusahaan, dan sapaan jika tersedia.

### 4.3 Daftar lokasi/branch

API:
`POST /transaction/v1/getLocation`

Header:
- `Forca-Token: <token dari session>`

Form data berdasarkan contoh:
- `ad_user_id`

Catatan penting:
- Contoh cURL sumber menuliskan nama parameter `ad_user_id ` dengan spasi di akhir (URL encoded sebagai `ad_user_id%20`). Verifikasi ke API apakah spasi tersebut memang diwajibkan atau hanya kesalahan penulisan. Implementasikan nama parameter yang sudah dikonfirmasi.

Data lokasi yang digunakan:
- `latitude`
- `longitude`
- `name`
- `isusefacedetection`
- `forca_branch_id`
- `forca_distance`
- `iswfh`

UI:
- Tampilkan daftar lokasi dalam dropdown/select.
- Setelah pengguna memilih branch, tampilkan nama branch dan informasi jarak/radius yang diberikan API.
- Jangan menganggap koordinat branch sebagai koordinat aktual perangkat.

### 4.4 Check-in dan check-out

API:
`POST /transaction/v1/insertAttendance`

Header:
- `Forca-Token: <token dari session>`

Form data:
- `nik`
- `status`: `in` untuk check-in, `out` untuk check-out
- `latitude`
- `longitude`
- `forca_distance`
- `forca_branch_id`
- `forca_deviceid`
- `forca_devicemodel`

Alur:
1. Pengguna memilih branch.
2. Pengguna menekan tombol “Ambil Lokasi Saya”.
3. Browser meminta izin Geolocation.
4. Ambil latitude dan longitude aktual perangkat.
5. Hitung jarak perangkat ke koordinat branch terpilih menggunakan perhitungan jarak geografis (misalnya Haversine).
6. Kirim nilai jarak dalam satuan yang telah dikonfirmasi sesuai kontrak API.
7. Pengguna menekan tombol Check-in atau Check-out.
8. Tampilkan dialog konfirmasi sebelum transaksi.
9. PHP memvalidasi session dan data wajib, lalu memanggil API HR.
10. Jika `codestatus` bernilai `S`, tampilkan hasil transaksi:
    - `forca_attendance_id`
    - `check_in`
    - `check_out`
    - `branch_checkin`
    - `branch_checkout`
    - `state`
    - `state_in`
    - `state_out`
11. Muat ulang status absensi hari ini dari API history.

Aturan UI:
- Jika hari ini belum check-in, tampilkan tombol Check-in.
- Jika sudah check-in tetapi belum check-out, tampilkan tombol Check-out saja.
- Jika sudah check-in dan check-out, nonaktifkan kedua tombol dan tampilkan status selesai.
- Status tombol harus ditentukan dari data API history, bukan hanya state Vue/local storage.
- Cegah klik ganda saat request sedang diproses.

### 4.5 Riwayat absensi hanya 3 hari kebelakang saja

API:
`POST /transaction/v1/getAttendanceHistory`

Header:
- `Forca-Token: <token dari session>`

Form data:
- `page`
- `NIK`
- `DateFrom`
- `DateTo`
- `perpage`

Data yang ditampilkan:
- `datedoc_checkin`
- `datedoc_checkout`
- `branch_checkin_name`
- `branch_checkout_name`
- `latitude_checkin`
- `longitude_checkin`
- `latitude_checkout`
- `longitude_checkout`
- `forca_distance_checkin`
- `forca_distance_checkout`
- `state`
- `state_in`
- `state_out`

Aturan status hari ini:
- Ambil riwayat dengan rentang tanggal hari ini.
- Cari record untuk tanggal hari ini.
- Jika `datedoc_checkin` terisi dan `datedoc_checkout` kosong, status adalah sudah check-in dan masih perlu check-out.
- Jika keduanya terisi, status absensi hari ini selesai.
- Perhatikan kemungkinan respons memiliki record dengan tanggal dokumen kosong; jangan menganggap record seperti itu sebagai transaksi hari ini tanpa verifikasi aturan API.

UI:
- Tabel/list riwayat dengan tanggal, jam masuk, jam keluar, branch, dan status.
- Filter tanggal awal dan akhir.
- Pagination mengikuti metadata API.

## 5. Rancangan halaman

### 5.1 Login
Komponen:
- Logo/judul aplikasi.
- Input username/email.
- Input password.
- Tombol Login.
- Indikator loading.
- Area pesan error.

### 5.2 Dashboard
Komponen:
- Sapaan dan tanggal.
- Foto dan informasi pengguna.
- Jam/tanggal perangkat.
- Status absensi hari ini.
- Dropdown pilihan branch.
- Tombol Ambil Lokasi Saya.
- Informasi koordinat GPS saat ini.
- Nama lokasi terpilih dan jarak ke branch.
- Tombol Check-in atau Check-out sesuai status.
- Ringkasan riwayat absensi terbaru.
- Tombol Logout.

### 5.3 Riwayat
Komponen:
- Filter tanggal.
- Daftar riwayat absensi.
- Status masuk/pulang.
- Pagination.

## 6. Struktur folder yang disarankan

```text
attendance-pwa/
├── index.php
├── login.php
├── dashboard.php
├── history.php
├── logout.php
├── api/
│   ├── login.php
│   ├── dashboard.php
│   ├── locations.php
│   ├── attendance.php
│   └── attendance-history.php
├── config/
│   ├── app.php
│   └── api.php
├── includes/
│   ├── bootstrap.php
│   ├── auth.php
│   └── hr_api.php
├── assets/
│   ├── css/
│   │   └── app.css
│   ├── js/
│   │   ├── app.js
│   │   └── components/
│   └── icons/
├── manifest.json
├── service-worker.js
└── README.md
```

## 7. Keamanan dan validasi

- Gunakan HTTPS untuk aplikasi dan komunikasi ke API HR.
- Simpan token API hanya di PHP session server-side.
- Simpan konfigurasi sensitif di file konfigurasi di luar web root atau environment variable.
- Jangan hardcode username, password, token, maupun cookie session dari contoh cURL.
- Kredensial dan token yang pernah dibagikan dalam dokumen/chat harus dianggap terekspos; lakukan rotasi password dan sesi/token terkait sebelum penggunaan nyata.
- Terapkan session cookie `HttpOnly`, `Secure`, dan `SameSite`.
- Regenerasi PHP session ID setelah login.
- Terapkan CSRF token untuk request yang mengubah data.
- Validasi tipe dan rentang latitude/longitude, status `in/out`, NIK, dan branch ID di backend.
- Batasi endpoint internal agar hanya dapat dipakai oleh session yang sudah login.
- Logout harus menghapus session server-side.
- Jangan cache endpoint API atau halaman yang berisi data pribadi/transaksi.
- Jangan mempercayai koordinat, jarak, NIK, device ID, maupun branch ID yang dikirim browser tanpa validasi backend.
- Geolocation browser membutuhkan izin pengguna dan umumnya hanya berjalan pada HTTPS atau localhost.
- Perlu diketahui bahwa lokasi dari browser dapat dimanipulasi; validasi jarak di sisi client saja bukan mekanisme anti-kecurangan yang kuat.

## 8. PWA dan mode offline

MVP PWA:
- Aplikasi dapat di-install.
- Memiliki ikon, nama aplikasi, tema, dan tampilan standalone.
- Aset CSS/JS/icon dapat dibuka dari cache.
- Saat offline, tampilkan pesan “Koneksi internet diperlukan untuk absensi”.
- Login, pengambilan data HR, check-in, dan check-out tetap membutuhkan koneksi internet.

Jangan menyimpan transaksi absensi untuk dikirim otomatis belakangan pada MVP. Pengiriman tertunda dapat menyebabkan waktu/lokasi transaksi tidak sesuai kondisi sebenarnya.

## 9. Tahapan pengerjaan / checklist

### Tahap 1 — Persiapan
- [x] Buat struktur folder PHP Native.
- [x] Buat konfigurasi base URL API HR.
- [x] Buat helper cURL untuk POST form-urlencoded.
- [x] Buat helper parsing dan validasi respons JSON.
- [x] Pastikan error API ditangani dengan konsisten.

### Tahap 2 — Login dan session
- [x] Buat halaman login Vue.
- [x] Buat endpoint internal `POST /api/login.php`.
- [x] Integrasikan API login HR.
- [x] Simpan token dan identitas minimum di PHP session.
- [x] Regenerasi session ID setelah login.
- [x] Buat logout dan proteksi halaman.

### Tahap 3 — Dashboard dan data pengguna
- [x] Buat endpoint internal dashboard.
- [x] Integrasikan `getUserInfo`.
- [x] Tampilkan informasi profil pengguna.
- [x] Tampilkan loading, empty state, dan error state.

### Tahap 4 — Lokasi dan GPS
- [x] Integrasikan `getLocation`.
- [ ] Verifikasi nama parameter `ad_user_id` terkait spasi pada contoh. *(Perlu uji live; fallback otomatis `ad_user_id ` sudah disiapkan di `config/api.php` & `includes/hr_api.php`)*
- [x] Tampilkan pilihan branch.
- [x] Implementasikan Geolocation browser.
- [x] Hitung jarak perangkat ke branch.
- [x] Tampilkan koordinat dan jarak sebelum absensi.

### Tahap 5 — Status dan transaksi absensi
- [x] Integrasikan `getAttendanceHistory` untuk tanggal hari ini.
- [x] Tentukan status belum check-in, sudah check-in, atau sudah check-out.
- [x] Tampilkan tombol yang sesuai status.
- [x] Integrasikan `insertAttendance` untuk status `in`.
- [x] Integrasikan `insertAttendance` untuk status `out`.
- [x] Tampilkan hasil transaksi dan refresh status dari API.
- [x] Cegah pengiriman transaksi ganda.

### Tahap 6 — Riwayat
- [x] Buat filter tanggal.
- [x] Integrasikan pagination API history.
- [x] Tampilkan detail check-in/check-out dan branch.
- [x] Tangani data kosong dan tanggal yang tidak memiliki absensi.

### Tahap 7 — PWA
- [x] Buat `manifest.json`.
- [x] Buat service worker.
- [x] Cache hanya aset statis.
- [x] Tambahkan ikon aplikasi.
- [ ] Uji instalasi PWA pada Android dan desktop.
- [ ] Uji tampilan offline.

### Tahap 8 — Pengujian
- [ ] Login berhasil dan gagal.
- [ ] Session tetap berjalan saat halaman di-refresh.
- [ ] Token tidak terlihat di browser DevTools/network response.
- [ ] Dashboard menampilkan profil sesuai API.
- [ ] Daftar branch tampil sesuai API.
- [ ] Izin GPS ditolak dan diberikan.
- [ ] Check-in berhasil dan gagal, Skip Dulu.
- [ ] Check-out berhasil dan gagal, Skip  Dulu.
- [ ] Tombol sesuai status history hari ini.
- [ ] Klik ganda tidak membuat transaksi ganda.
- [ ] Riwayat dan pagination berjalan.
- [ ] Logout mengakhiri session.
- [ ] PWA dapat dipasang dan aset statis tersedia offline.

## 10. Hal yang perlu dikonfirmasi sebelum implementasi

- [ ] Apakah API HR benar-benar membutuhkan header Cookie `session_id` selain `Forca-Token`? kalo sudah login tetap di dashboard.
- [ ] Satuan `forca_distance` yang diharapkan API: meter
- [ ] Apakah `forca_distance` harus dihitung oleh aplikasi dari Pin Maps
- [ ] Apakah API memiliki aturan toleransi jarak dan validasi branch di server?
- [ ] Apakah `forca_devicemodel` boleh menggunakan user-agent/browser atau harus memakai model perangkat tertentu? Tidak. Harus didapatkan dari getuserinfo.
- [ ] Bagaimana API membedakan record absensi hari ini jika `datedoc_checkin` kosong ? betul lihat datedoc_checkin kosong
- [ ] Apakah API mendukung CORS tidak relevan untuk desain ini karena browser hanya memanggil backend PHP satu domain; namun server PHP tetap harus dapat menjangkau host API HR. betul

## 11. Kriteria selesai (MVP)

MVP dinyatakan selesai jika pengguna dapat:
1. Login dengan akun HR.
2. Melihat profil pada dashboard.
3. Memilih branch dari daftar API.
4. Mengambil lokasi GPS perangkat.
5. Melakukan check-in satu kali sesuai status absensi.
6. Melakukan check-out setelah check-in.
7. Melihat riwayat absensi.
8. Memasang aplikasi sebagai PWA.
9. Menggunakan shell aplikasi saat offline, dengan transaksi absensi dinonaktifkan sampai koneksi kembali.

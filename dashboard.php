<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth_page();
send_no_cache_headers();

render_page_head('Dashboard', ['leaflet' => true]);
?>
<div id="dashboard-app" v-cloak>
    <div v-if="!isOnline" class="offline-banner" role="alert">
        <strong>Offline:</strong> Koneksi internet diperlukan untuk absensi.
    </div>

    <header class="topbar">
        <div class="topbar-inner">
            <a href="<?= htmlspecialchars(app_url('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>" class="topbar-brand">
                <img src="<?= htmlspecialchars(app_url('assets/icons/icon-192.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Logo" class="topbar-logo">
                <span>HackAttend</span>
            </a>

            <nav class="topbar-nav" aria-label="Navigasi utama">
                <a href="<?= htmlspecialchars(app_url('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-link active">Dashboard</a>
                <a href="<?= htmlspecialchars(app_url('history.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-link">Riwayat</a>
            </nav>

            <div class="topbar-actions">
                <button v-if="canInstall" type="button" class="btn btn-outline btn-sm" @click="installPwa">
                    Pasang PWA
                </button>
                <button type="button" class="btn btn-ghost btn-sm" @click="logout" :disabled="loggingOut">
                    {{ loggingOut ? 'Keluar...' : 'Logout' }}
                </button>
            </div>
        </div>
    </header>

    <main class="container page-content">
        <div v-if="dryRunMode" class="alert alert-warning">
            <strong>Mode Simulasi (Dry-Run) Aktif:</strong> Transaksi check-in/check-out tidak dikirim ke server HR live.
        </div>

        <div v-if="pageError" class="alert alert-error" role="alert">
            <div>{{ pageError }}</div>
            <button type="button" class="btn btn-outline btn-sm" @click="loadInitialData">Muat Ulang</button>
        </div>

        <section class="grid-two">
            <!-- Kartu Profil & Sapaan -->
            <div class="card">
                <div v-if="loadingDashboard" class="skeleton-box">
                    <div class="skeleton-line wide"></div>
                    <div class="skeleton-line"></div>
                    <div class="skeleton-line short"></div>
                </div>
                <div v-else class="profile-card">
                    <div class="greeting-row">
                        <div>
                            <p class="greeting-text">{{ profile.greetings_text || 'Selamat Datang' }}</p>
                            <p class="muted-text">{{ profile.greetings_date || deviceDateFormatted }}</p>
                        </div>
                        <div class="clock-box">
                            <span class="clock-time">{{ deviceTimeFormatted }}</span>
                            <span class="clock-label">Waktu Perangkat</span>
                        </div>
                    </div>

                    <div class="profile-main">
                        <img
                            v-if="profile.image && !avatarBroken"
                            :src="profile.image"
                            :alt="profile.name || 'Foto Profil'"
                            class="avatar-img"
                            @error="avatarBroken = true"
                        >
                        <div v-else class="avatar-fallback">{{ userInitials }}</div>

                        <div class="profile-details">
                            <h2>{{ profile.name || '-' }}</h2>
                            <p class="badge-row">
                                <span class="badge badge-neutral">NIK: {{ profile.nik || '-' }}</span>
                                <span v-if="profile.ess_version" class="badge badge-info">ESS {{ profile.ess_version }}</span>
                            </p>
                            <dl class="meta-grid">
                                <div>
                                    <dt>Email</dt>
                                    <dd>{{ profile.email || '-' }}</dd>
                                </div>
                                <div>
                                    <dt>Telepon</dt>
                                    <dd>{{ profile.phone || '-' }}</dd>
                                </div>
                                <div>
                                    <dt>Company / Dept</dt>
                                    <dd>{{ [profile.company_id, profile.department_id].filter(Boolean).join(' / ') || '-' }}</dd>
                                </div>
                                <div>
                                    <dt>Jabatan / Model</dt>
                                    <dd>{{ [profile.job_id, profile.forca_devicemodel].filter(Boolean).join(' • ') || '-' }}</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Kartu Status Absensi Hari Ini -->
            <div class="card">
                <div class="card-header">
                    <h3>Status Absensi Hari Ini</h3>
                    <button type="button" class="btn btn-ghost btn-sm" @click="refreshTodayAndRecent" :disabled="loadingDashboard || !isOnline">
                        Refresh
                    </button>
                </div>

                <div v-if="loadingDashboard" class="skeleton-box">
                    <div class="skeleton-line"></div>
                    <div class="skeleton-line short"></div>
                </div>
                <div v-else>
                    <div class="status-pill-wrap">
                        <span class="status-pill" :class="todayStatusClass">{{ todayStatus.label }}</span>
                    </div>

                    <div v-if="todayStatusError" class="alert alert-warning">
                        {{ todayStatusError }}
                    </div>

                    <div v-if="todayStatus.today_record" class="today-summary-grid">
                        <div class="summary-item">
                            <span class="summary-label">Check-in</span>
                            <strong>{{ todayStatus.today_record.datedoc_checkin || '-' }}</strong>
                            <small class="muted-text">{{ todayStatus.today_record.branch_checkin_name || '-' }}</small>
                        </div>
                        <div class="summary-item">
                            <span class="summary-label">Check-out</span>
                            <strong>{{ todayStatus.today_record.datedoc_checkout || 'Belum Check-out' }}</strong>
                            <small class="muted-text">{{ todayStatus.today_record.branch_checkout_name || '-' }}</small>
                        </div>
                    </div>
                    <p v-else class="muted-text">
                        Belum ada catatan check-in yang tercatat untuk hari ini.
                    </p>
                </div>
            </div>
        </section>

        <!-- Kartu Lokasi, GPS, Pin Maps & Aksi Absensi -->
        <section class="card attendance-card">
            <div class="card-header">
                <div>
                    <h3>Lokasi &amp; Transaksi Absensi</h3>
                    <p class="muted-text">Pilih branch, ambil GPS perangkat atau sesuaikan Pin Maps, lalu kirim absensi.</p>
                </div>
            </div>

            <div class="attendance-grid">
                <div class="attendance-controls">
                    <div class="form-group">
                        <label for="branchSelect">Lokasi / Branch Absensi</label>
                        <select
                            id="branchSelect"
                            v-model="selectedBranchId"
                            :disabled="loadingLocations || submittingAttendance || !isOnline"
                            @change="onBranchChange"
                        >
                            <option value="">-- Pilih Branch --</option>
                            <option
                                v-for="loc in locations"
                                :key="loc.forca_branch_id"
                                :value="loc.forca_branch_id"
                            >
                                {{ loc.name }} (Radius: {{ loc.forca_distance }} m{{ loc.iswfh ? ' • WFH' : '' }})
                            </option>
                        </select>
                    </div>

                    <div v-if="selectedBranch" class="branch-info-box">
                        <div class="branch-info-title">
                            <strong>{{ selectedBranch.name }}</strong>
                            <span v-if="selectedBranch.iswfh" class="badge badge-info">WFH</span>
                            <span v-if="selectedBranch.isusefacedetection" class="badge badge-warning">Face Detection</span>
                        </div>
                        <p class="muted-text">
                            Koordinat Branch: {{ formatCoord(selectedBranch.latitude) }}, {{ formatCoord(selectedBranch.longitude) }}
                            • Batas Radius: <strong>{{ selectedBranch.forca_distance }} meter</strong>
                        </p>
                    </div>

                    <div class="gps-actions">
                        <button
                            type="button"
                            class="btn btn-outline"
                            @click="captureGpsLocation"
                            :disabled="gettingLocation || submittingAttendance"
                        >
                            <span v-if="gettingLocation" class="spinner dark" aria-hidden="true"></span>
                            <span>{{ gettingLocation ? 'Mengambil GPS...' : 'Ambil Lokasi Saya (GPS)' }}</span>
                        </button>
                        <button
                            v-if="gpsCoords && pinModified"
                            type="button"
                            class="btn btn-ghost btn-sm"
                            @click="resetPinToGps"
                        >
                            Reset Pin ke GPS
                        </button>
                    </div>

                    <div v-if="gpsError" class="alert alert-error" role="alert">
                        {{ gpsError }}
                    </div>

                    <div v-if="pinCoords" class="coord-summary">
                        <div class="coord-row">
                            <span>Titik Pin ({{ pinModified ? 'Pin Maps Manual' : 'GPS Perangkat' }}):</span>
                            <strong>{{ formatCoord(pinCoords.lat) }}, {{ formatCoord(pinCoords.lng) }}</strong>
                        </div>
                        <div v-if="gpsAccuracy !== null" class="coord-row">
                            <span>Akurasi GPS:</span>
                            <span>±{{ Math.round(gpsAccuracy) }} meter</span>
                        </div>
                        <div v-if="calculatedDistanceMeters !== null" class="coord-row">
                            <span>Jarak ke Branch:</span>
                            <strong :class="isWithinRadius ? 'text-success' : 'text-warning'">
                                {{ calculatedDistanceMeters }} meter
                                <template v-if="selectedBranch">
                                    ({{ selectedBranch.iswfh ? 'WFH' : (isWithinRadius ? 'Dalam radius' : 'Di luar radius ' + selectedBranch.forca_distance + ' m') }})
                                </template>
                            </strong>
                        </div>
                        <div class="coord-row">
                            <span>Alamat Lokasi:</span>
                            <span class="muted-text">{{ resolvingLocation ? 'Mencari alamat...' : (pinLocationAddress || (selectedBranch ? selectedBranch.name : '-')) }}</span>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="deviceModelInput">
                            Model Perangkat (<code>forca_devicemodel</code>)
                            <span v-if="deviceModelFromHistory" class="badge badge-info">Dari Riwayat Check-in</span>
                            <span v-else class="badge badge-warning">Wajib Isi Manual</span>
                        </label>
                        <input
                            id="deviceModelInput"
                            v-model.trim="deviceModelInput"
                            type="text"
                            maxlength="100"
                            placeholder="Contoh: 2312FPCA6G"
                            :readonly="deviceModelFromHistory"
                            :disabled="submittingAttendance"
                            required
                        >
                        <small v-if="!deviceModelFromHistory" class="muted-text">
                            <code>forca_devicemodel_checkin</code> tidak ditemukan pada riwayat 30 hari terakhir (<code>getAttendanceHistory</code>). Silakan isi manual model perangkat Anda.
                        </small>
                    </div>

                    <div v-if="attendanceError" class="alert alert-error" role="alert">
                        {{ attendanceError }}
                    </div>

                    <div v-if="transactionResult" class="alert alert-success" role="status">
                        <strong>{{ transactionMessage }}</strong>
                        <ul class="tx-list">
                            <li v-if="transactionResult.forca_attendance_id">ID Transaksi: {{ transactionResult.forca_attendance_id }}</li>
                            <li v-if="transactionResult.check_in">Check-in: {{ transactionResult.check_in }} ({{ transactionResult.branch_checkin || '-' }})</li>
                            <li v-if="transactionResult.check_out">Check-out: {{ transactionResult.check_out }} ({{ transactionResult.branch_checkout || '-' }})</li>
                            <li v-if="transactionResult.state">Status: {{ transactionResult.state }}</li>
                        </ul>
                    </div>

                    <div class="attendance-cta">
                        <button
                            v-if="todayStatus.can_checkin"
                            type="button"
                            class="btn btn-primary btn-lg btn-block"
                            :disabled="!canSubmitAttendance"
                            @click="openConfirmModal('in')"
                        >
                            Check-in Sekarang
                        </button>

                        <button
                            v-else-if="todayStatus.can_checkout"
                            type="button"
                            class="btn btn-accent btn-lg btn-block"
                            :disabled="!canSubmitAttendance"
                            @click="openConfirmModal('out')"
                        >
                            Check-out Sekarang
                        </button>

                        <button
                            v-else
                            type="button"
                            class="btn btn-disabled btn-lg btn-block"
                            disabled
                        >
                            {{ todayStatus.status === 'completed' ? 'Absensi Hari Ini Selesai' : 'Menunggu Status Absensi' }}
                        </button>
                    </div>
                </div>

                <!-- Peta Interaktif Pin Maps -->
                <div class="map-panel">
                    <div class="map-header">
                        <strong>Pin Maps Lokasi</strong>
                        <small class="muted-text">Klik peta atau seret pin hijau untuk menyesuaikan titik lokasi.</small>
                    </div>
                    <div id="attendance-map" class="map-canvas" aria-label="Peta lokasi absensi">
                        <div v-if="!leafletReady" class="map-fallback">
                            Peta interaktif tidak tersedia saat offline atau gagal dimuat. Pengambilan koordinat GPS tetap dapat digunakan.
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Ringkasan Riwayat Terbaru (3 hari terakhir) -->
        <section class="card">
            <div class="card-header">
                <div>
                    <h3>Ringkasan Riwayat 3 Hari Terakhir</h3>
                    <p class="muted-text">Menampilkan catatan absensi terbaru.</p>
                </div>
                <a href="<?= htmlspecialchars(app_url('history.php'), ENT_QUOTES, 'UTF-8') ?>" class="btn btn-outline btn-sm">
                    Lihat Semua Riwayat
                </a>
            </div>

            <div v-if="loadingRecent" class="skeleton-box">
                <div class="skeleton-line wide"></div>
                <div class="skeleton-line"></div>
            </div>
            <div v-else-if="recentError" class="alert alert-error">
                {{ recentError }}
            </div>
            <div v-else-if="recentRecords.length === 0" class="empty-state">
                Belum ada riwayat absensi dalam 3 hari terakhir.
            </div>
            <div v-else class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Branch Masuk / Pulang</th>
                            <th>Jarak</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(item, idx) in recentRecords" :key="idx">
                            <td>{{ item.datedoc_checkin || '-' }}</td>
                            <td>{{ item.datedoc_checkout || '-' }}</td>
                            <td>
                                <div>In: {{ item.branch_checkin_name || '-' }}</div>
                                <div class="muted-text">Out: {{ item.branch_checkout_name || '-' }}</div>
                            </td>
                            <td>
                                <div>In: {{ formatDistance(item.forca_distance_checkin) }}</div>
                                <div class="muted-text">Out: {{ formatDistance(item.forca_distance_checkout) }}</div>
                            </td>
                            <td>
                                <span class="badge badge-neutral">{{ item.state || item.state_in || '-' }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </main>

    <!-- Modal Konfirmasi Absensi -->
    <div v-if="confirmAction" class="modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="confirmTitle">
        <div class="modal-card">
            <h3 id="confirmTitle">Konfirmasi {{ confirmAction === 'in' ? 'Check-in' : 'Check-out' }}</h3>
            <p class="muted-text">Pastikan data berikut sudah benar sebelum dikirim:</p>
            <dl class="confirm-details">
                <div>
                    <dt>Aksi</dt>
                    <dd><strong>{{ confirmAction === 'in' ? 'CHECK-IN' : 'CHECK-OUT' }}</strong></dd>
                </div>
                <div>
                    <dt>Branch</dt>
                    <dd>{{ selectedBranch ? selectedBranch.name : '-' }}</dd>
                </div>
                <div>
                    <dt>Koordinat Pin</dt>
                    <dd>{{ pinCoords ? (formatCoord(pinCoords.lat) + ', ' + formatCoord(pinCoords.lng)) : '-' }}</dd>
                </div>
                <div>
                    <dt>Jarak ke Branch</dt>
                    <dd>{{ calculatedDistanceMeters !== null ? calculatedDistanceMeters + ' meter' : '-' }}</dd>
                </div>
                <div>
                    <dt>Model Perangkat</dt>
                    <dd>{{ deviceModelInput || '-' }}</dd>
                </div>
                <div>
                    <dt>Lokasi</dt>
                    <dd>{{ pinLocationAddress || (selectedBranch ? selectedBranch.name : '-') }}</dd>
                </div>
            </dl>
            <div class="modal-actions">
                <button type="button" class="btn btn-ghost" @click="confirmAction = null" :disabled="submittingAttendance">
                    Batal
                </button>
                <button type="button" class="btn btn-primary" @click="submitAttendance" :disabled="submittingAttendance">
                    <span v-if="submittingAttendance" class="spinner" aria-hidden="true"></span>
                    <span>{{ submittingAttendance ? 'Mengirim...' : 'Ya, Kirim Sekarang' }}</span>
                </button>
            </div>
        </div>
    </div>
</div>
<?php
render_page_scripts(['assets/js/components/dashboard-app.js'], ['leaflet' => true]);

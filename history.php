<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

require_auth_page();
send_no_cache_headers();

render_page_head('Riwayat Absensi');
?>
<div id="history-app" v-cloak>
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
                <a href="<?= htmlspecialchars(app_url('dashboard.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-link">Dashboard</a>
                <a href="<?= htmlspecialchars(app_url('history.php'), ENT_QUOTES, 'UTF-8') ?>" class="nav-link active">Riwayat</a>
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
        <section class="card">
            <div class="card-header">
                <div>
                    <h2>Riwayat Absensi</h2>
                    <p class="muted-text">Dibatasi maksimal 3 hari kebelakang ({{ minDate }} s/d {{ maxDate }}).</p>
                </div>
            </div>

            <form @submit.prevent="applyFilter" class="filter-bar">
                <div class="form-group">
                    <label for="dateFrom">Tanggal Awal</label>
                    <input
                        id="dateFrom"
                        v-model="dateFrom"
                        type="date"
                        :min="minDate"
                        :max="dateTo || maxDate"
                        required
                    >
                </div>
                <div class="form-group">
                    <label for="dateTo">Tanggal Akhir</label>
                    <input
                        id="dateTo"
                        v-model="dateTo"
                        type="date"
                        :min="dateFrom || minDate"
                        :max="maxDate"
                        required
                    >
                </div>
                <div class="filter-actions">
                    <button type="submit" class="btn btn-primary" :disabled="loading || !isOnline">
                        <span v-if="loading" class="spinner" aria-hidden="true"></span>
                        <span>{{ loading ? 'Memuat...' : 'Tampilkan' }}</span>
                    </button>
                </div>
            </form>

            <div v-if="errorMessage" class="alert alert-error" role="alert">
                {{ errorMessage }}
            </div>

            <div v-if="loading" class="skeleton-box">
                <div class="skeleton-line wide"></div>
                <div class="skeleton-line"></div>
                <div class="skeleton-line"></div>
            </div>

            <div v-else-if="records.length === 0" class="empty-state">
                Tidak ada data absensi pada rentang tanggal yang dipilih.
            </div>

            <div v-else class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Check-in</th>
                            <th>Check-out</th>
                            <th>Branch Check-in</th>
                            <th>Branch Check-out</th>
                            <th>Koordinat &amp; Jarak</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(row, index) in records" :key="index">
                            <td>{{ row.datedoc_checkin || '-' }}</td>
                            <td>{{ row.datedoc_checkout || '-' }}</td>
                            <td>{{ row.branch_checkin_name || '-' }}</td>
                            <td>{{ row.branch_checkout_name || '-' }}</td>
                            <td>
                                <div>
                                    <small>In: {{ formatPair(row.latitude_checkin, row.longitude_checkin) }} ({{ formatDistance(row.forca_distance_checkin) }})</small>
                                </div>
                                <div>
                                    <small class="muted-text">Out: {{ formatPair(row.latitude_checkout, row.longitude_checkout) }} ({{ formatDistance(row.forca_distance_checkout) }})</small>
                                </div>
                            </td>
                            <td>
                                <div class="badge-stack">
                                    <span class="badge badge-neutral">{{ row.state || '-' }}</span>
                                    <small v-if="row.state_in" class="muted-text">In: {{ row.state_in }}</small>
                                    <small v-if="row.state_out" class="muted-text">Out: {{ row.state_out }}</small>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="pagination.total_pages > 1 || records.length > 0" class="pagination-bar">
                <span class="muted-text">
                    Halaman {{ pagination.page }} dari {{ pagination.total_pages }} (Total: {{ pagination.total }} data)
                </span>
                <div class="pagination-buttons">
                    <button
                        type="button"
                        class="btn btn-outline btn-sm"
                        :disabled="loading || pagination.page <= 1 || !isOnline"
                        @click="goToPage(pagination.page - 1)"
                    >
                        Sebelumnya
                    </button>
                    <button
                        type="button"
                        class="btn btn-outline btn-sm"
                        :disabled="loading || pagination.page >= pagination.total_pages || !isOnline"
                        @click="goToPage(pagination.page + 1)"
                    >
                        Berikutnya
                    </button>
                </div>
            </div>
        </section>
    </main>
</div>
<?php
render_page_scripts(['assets/js/components/history-app.js']);

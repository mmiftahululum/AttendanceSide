<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/layout.php';

redirect_if_logged_in();
send_no_cache_headers();

render_page_head('Login');
?>
<div id="login-app" v-cloak>
    <div v-if="!isOnline" class="offline-banner" role="alert">
        <strong>Offline:</strong> Koneksi internet diperlukan untuk absensi.
    </div>

    <main class="auth-shell">
        <section class="auth-card">
            <div class="auth-brand">
                <img src="<?= htmlspecialchars(app_url('assets/icons/icon-192.svg'), ENT_QUOTES, 'UTF-8') ?>" alt="Logo HackAttend" class="brand-logo">
                <div>
                    <h1>HackAttend</h1>
                    <p>Aplikasi Absensi Karyawan PWA</p>
                </div>
            </div>

            <form @submit.prevent="submitLogin" class="auth-form" novalidate>
                <div class="form-group">
                    <label for="username">Username / Email HR</label>
                    <input
                        id="username"
                        v-model.trim="username"
                        type="text"
                        autocomplete="username"
                        placeholder="Masukkan username HR"
                        :disabled="loading || !isOnline"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input
                            id="password"
                            v-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            autocomplete="current-password"
                            placeholder="Masukkan password"
                            :disabled="loading || !isOnline"
                            required
                        >
                        <button
                            type="button"
                            class="btn-ghost btn-sm"
                            @click="showPassword = !showPassword"
                            :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                        >
                            {{ showPassword ? 'Sembunyikan' : 'Lihat' }}
                        </button>
                    </div>
                </div>

                <div v-if="errorMessage" class="alert alert-error" role="alert">
                    {{ errorMessage }}
                </div>

                <button
                    type="submit"
                    class="btn btn-primary btn-block"
                    :disabled="loading || !isOnline"
                >
                    <span v-if="loading" class="spinner" aria-hidden="true"></span>
                    <span>{{ loading ? 'Memproses Login...' : 'Masuk' }}</span>
                </button>
            </form>

            <div class="auth-footer">
                <button v-if="canInstall" type="button" class="btn btn-outline btn-sm" @click="installPwa">
                    Pasang Aplikasi (PWA)
                </button>
                <small class="muted-text">Gunakan akun HR resmi untuk melakukan absensi.</small>
            </div>
        </section>
    </main>
</div>
<?php
render_page_scripts(['assets/js/components/login-app.js']);

(function () {
    'use strict';

    const { createApp } = Vue;

    createApp({
        data() {
            return {
                username: '',
                password: '',
                showPassword: false,
                loading: false,
                errorMessage: '',
                isOnline: navigator.onLine,
                canInstall: false,
            };
        },
        mounted() {
            window.addEventListener('online', this.syncOnlineStatus);
            window.addEventListener('offline', this.syncOnlineStatus);
            this._unsubInstall = window.HackAttend.onInstallAvailabilityChange((avail) => {
                this.canInstall = avail;
            });
        },
        beforeUnmount() {
            window.removeEventListener('online', this.syncOnlineStatus);
            window.removeEventListener('offline', this.syncOnlineStatus);
            if (this._unsubInstall) {
                this._unsubInstall();
            }
        },
        methods: {
            syncOnlineStatus() {
                this.isOnline = navigator.onLine;
            },
            installPwa() {
                window.HackAttend.promptInstall();
            },
            async submitLogin() {
                if (this.loading) {
                    return;
                }
                this.errorMessage = '';

                if (!this.isOnline) {
                    this.errorMessage = 'Koneksi internet diperlukan untuk login dan absensi.';
                    return;
                }

                if (!this.username || !this.password) {
                    this.errorMessage = 'Username dan password wajib diisi.';
                    return;
                }

                this.loading = true;
                try {
                    const res = await window.HackAttend.request('api/login.php', {
                        method: 'POST',
                        skipAuthRedirect: true,
                        body: {
                            username: this.username,
                            password: this.password,
                        },
                    });
                    window.location.href = res.redirect || window.HackAttend.url('dashboard.php');
                } catch (err) {
                    this.errorMessage = err.message || 'Gagal login. Periksa kembali kredensial Anda.';
                } finally {
                    this.loading = false;
                }
            },
        },
    }).mount('#login-app');
})();

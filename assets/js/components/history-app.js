(function () {
    'use strict';

    const { createApp } = Vue;

    function formatYmd(date) {
        const y = date.getFullYear();
        const m = String(date.getMonth() + 1).padStart(2, '0');
        const d = String(date.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
    }

    createApp({
        data() {
            const today = new Date();
            const minDateObj = new Date(today.getFullYear(), today.getMonth(), today.getDate() - 3);
            const todayStr = formatYmd(today);
            const minStr = formatYmd(minDateObj);

            return {
                isOnline: navigator.onLine,
                canInstall: false,
                loggingOut: false,
                loading: true,
                errorMessage: '',

                dateFrom: minStr,
                dateTo: todayStr,
                minDate: minStr,
                maxDate: todayStr,

                records: [],
                pagination: {
                    page: 1,
                    perpage: 10,
                    total: 0,
                    total_pages: 1,
                },
            };
        },
        mounted() {
            window.addEventListener('online', this.syncOnlineStatus);
            window.addEventListener('offline', this.syncOnlineStatus);
            this._unsubInstall = window.HackAttend.onInstallAvailabilityChange((avail) => {
                this.canInstall = avail;
            });

            this.fetchHistory(1);
        },
        beforeUnmount() {
            window.removeEventListener('online', this.syncOnlineStatus);
            window.removeEventListener('offline', this.syncOnlineStatus);
            if (this._unsubInstall) this._unsubInstall();
        },
        methods: {
            syncOnlineStatus() {
                this.isOnline = navigator.onLine;
            },
            installPwa() {
                window.HackAttend.promptInstall();
            },
            logout() {
                if (this.loggingOut) return;
                this.loggingOut = true;
                window.HackAttend.logout();
            },
            formatPair(lat, lng) {
                if ((lat === '' || lat === null || lat === undefined) && (lng === '' || lng === null || lng === undefined)) {
                    return '-';
                }
                return (lat || '-') + ', ' + (lng || '-');
            },
            formatDistance(val) {
                if (val === '' || val === null || val === undefined) return '-';
                return val + ' m';
            },
            applyFilter() {
                this.fetchHistory(1);
            },
            goToPage(page) {
                if (page < 1 || page > this.pagination.total_pages) return;
                this.fetchHistory(page);
            },
            async fetchHistory(page) {
                if (!this.isOnline) {
                    this.loading = false;
                    this.errorMessage = 'Koneksi internet diperlukan untuk memuat riwayat absensi.';
                    return;
                }

                this.errorMessage = '';
                if (this.dateFrom > this.dateTo) {
                    this.errorMessage = 'Tanggal awal tidak boleh lebih besar dari tanggal akhir.';
                    return;
                }

                this.loading = true;
                try {
                    const params = new URLSearchParams({
                        date_from: this.dateFrom,
                        date_to: this.dateTo,
                        page: String(page),
                        perpage: String(this.pagination.perpage),
                    });

                    const res = await window.HackAttend.request('api/attendance-history.php?' + params.toString());
                    this.records = Array.isArray(res.records) ? res.records : [];
                    if (res.pagination) {
                        this.pagination = res.pagination;
                    }
                    if (res.filters) {
                        this.minDate = res.filters.min_date || this.minDate;
                        this.maxDate = res.filters.max_date || this.maxDate;
                    }
                } catch (err) {
                    this.errorMessage = err.message || 'Gagal memuat riwayat absensi.';
                    this.records = [];
                } finally {
                    this.loading = false;
                }
            },
        },
    }).mount('#history-app');
})();

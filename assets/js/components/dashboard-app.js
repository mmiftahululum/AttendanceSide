(function () {
    'use strict';

    const { createApp } = Vue;

    createApp({
        data() {
            return {
                isOnline: navigator.onLine,
                canInstall: false,
                loggingOut: false,
                dryRunMode: false,

                loadingDashboard: true,
                loadingLocations: true,
                loadingRecent: true,
                pageError: '',
                todayStatusError: '',
                recentError: '',

                profile: {},
                deviceModelInput: '',
                deviceModelFromHistory: false,
                todayStatus: {
                    status: 'unknown',
                    label: 'Memuat status...',
                    can_checkin: false,
                    can_checkout: false,
                    today_record: null,
                },
                locations: [],
                selectedBranchId: '',
                recentRecords: [],

                now: new Date(),

                // GPS & Pin Maps state
                gettingLocation: false,
                gpsError: '',
                gpsCoords: null,
                gpsAccuracy: null,
                pinCoords: null,
                pinModified: false,
                pinLocationAddress: '',
                resolvingLocation: false,
                leafletReady: typeof window.L !== 'undefined',

                // Transaksi state
                confirmAction: null,
                submittingAttendance: false,
                attendanceError: '',
                transactionResult: null,
                transactionMessage: '',
            };
        },
        computed: {
            userInitials() {
                const name = (this.profile.name || '').trim();
                if (!name) return 'HA';
                const parts = name.split(/\s+/).slice(0, 2);
                return parts.map((p) => p.charAt(0).toUpperCase()).join('');
            },
            deviceTimeFormatted() {
                return this.now.toLocaleTimeString('id-ID', {
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                });
            },
            deviceDateFormatted() {
                return this.now.toLocaleDateString('id-ID', {
                    weekday: 'long',
                    day: 'numeric',
                    month: 'long',
                    year: 'numeric',
                });
            },
            todayStatusClass() {
                if (this.todayStatus.status === 'completed') return 'completed';
                if (this.todayStatus.status === 'checked_in') return 'active';
                return 'pending';
            },
            selectedBranch() {
                return this.locations.find((loc) => loc.forca_branch_id === this.selectedBranchId) || null;
            },
            calculatedDistanceMeters() {
                if (!this.pinCoords || !this.selectedBranch) return null;
                if (this.selectedBranch.latitude === null || this.selectedBranch.longitude === null) return null;
                return Math.round(window.HackAttend.haversineMeters(
                    this.pinCoords.lat,
                    this.pinCoords.lng,
                    Number(this.selectedBranch.latitude),
                    Number(this.selectedBranch.longitude)
                ));
            },
            isWithinRadius() {
                if (!this.selectedBranch || this.calculatedDistanceMeters === null) return true;
                if (this.selectedBranch.iswfh) return true;
                const limit = Number(this.selectedBranch.forca_distance || 0);
                if (limit <= 0) return true;
                return this.calculatedDistanceMeters <= limit;
            },
            canSubmitAttendance() {
                return Boolean(
                    this.isOnline
                    && this.selectedBranch
                    && this.pinCoords
                    && this.deviceModelInput
                    && !this.submittingAttendance
                    && !this.loadingDashboard
                );
            },
        },
        mounted() {
            window.addEventListener('online', this.syncOnlineStatus);
            window.addEventListener('offline', this.syncOnlineStatus);
            this._unsubInstall = window.HackAttend.onInstallAvailabilityChange((avail) => {
                this.canInstall = avail;
            });
            this._clockTimer = setInterval(() => {
                this.now = new Date();
            }, 1000);

            this.initMap();
            this.loadInitialData();
        },
        beforeUnmount() {
            window.removeEventListener('online', this.syncOnlineStatus);
            window.removeEventListener('offline', this.syncOnlineStatus);
            if (this._unsubInstall) this._unsubInstall();
            if (this._clockTimer) clearInterval(this._clockTimer);
            if (this._map) {
                this._map.remove();
                this._map = null;
            }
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
            formatCoord(val) {
                if (val === null || val === undefined || val === '') return '-';
                const num = Number(val);
                return Number.isFinite(num) ? num.toFixed(6) : '-';
            },
            formatDistance(val) {
                if (val === null || val === undefined || val === '') return '-';
                return val + ' m';
            },
            async loadInitialData() {
                this.pageError = '';
                await Promise.all([
                    this.fetchDashboard(),
                    this.fetchLocations(),
                    this.fetchRecentHistory(),
                ]);
            },
            async refreshTodayAndRecent() {
                await Promise.all([
                    this.fetchDashboard(),
                    this.fetchRecentHistory(),
                ]);
            },
            async fetchDashboard() {
                this.loadingDashboard = true;
                try {
                    const res = await window.HackAttend.request('api/dashboard.php');
                    this.profile = res.profile || {};
                    if (this.profile.forca_devicemodel) {
                        this.deviceModelInput = this.profile.forca_devicemodel;
                        this.deviceModelFromHistory = res.devicemodel_source === 'history';
                    } else if (!this.deviceModelFromHistory) {
                        this.deviceModelFromHistory = false;
                    }
                    this.todayStatus = res.today_status || this.todayStatus;
                    this.todayStatusError = res.today_status_error || '';
                    this.dryRunMode = Boolean(res.attendance_dry_run);
                } catch (err) {
                    this.pageError = err.message || 'Gagal memuat data dashboard.';
                    this.todayStatus = Object.assign({}, this.todayStatus, {
                        status: 'unknown',
                        label: 'Gagal memuat status absensi',
                        can_checkin: false,
                        can_checkout: false,
                    });
                } finally {
                    this.loadingDashboard = false;
                }
            },
            async fetchLocations() {
                this.loadingLocations = true;
                try {
                    const res = await window.HackAttend.request('api/locations.php');
                    this.locations = Array.isArray(res.locations) ? res.locations : [];
                    if (!this.selectedBranchId && this.locations.length > 0) {
                        this.selectedBranchId = this.locations[0].forca_branch_id;
                    }
                    this.$nextTick(() => this.updateMapLayers());
                } catch (err) {
                    if (!this.pageError) {
                        this.pageError = err.message || 'Gagal memuat daftar branch.';
                    }
                } finally {
                    this.loadingLocations = false;
                }
            },
            async fetchRecentHistory() {
                this.loadingRecent = true;
                this.recentError = '';
                try {
                    const res = await window.HackAttend.request('api/attendance-history.php?page=1&perpage=5');
                    this.recentRecords = Array.isArray(res.records) ? res.records : [];
                } catch (err) {
                    this.recentRecords = [];
                    this.recentError = err.message || 'Gagal memuat ringkasan riwayat absensi.';
                } finally {
                    this.loadingRecent = false;
                }
            },
            initMap() {
                if (typeof window.L === 'undefined') {
                    this.leafletReady = false;
                    return;
                }
                const el = document.getElementById('attendance-map');
                if (!el) return;

                this.leafletReady = true;
                this._map = L.map(el, {
                    center: [-6.2088, 106.8456],
                    zoom: 15,
                });

                L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                    maxZoom: 19,
                    attribution: '&copy; OpenStreetMap contributors',
                }).addTo(this._map);

                this._map.on('click', (e) => {
                    this.setPinCoords(e.latlng.lat, e.latlng.lng, true);
                });
            },
            onBranchChange() {
                this.attendanceError = '';
                this.updateMapLayers();
            },
            setPinCoords(lat, lng, isManualAdjustment) {
                this.pinCoords = { lat: Number(lat), lng: Number(lng) };
                this.pinModified = Boolean(isManualAdjustment);
                this.gpsError = '';
                this.updateMapLayers();
                this.scheduleReverseGeocode(this.pinCoords.lat, this.pinCoords.lng);
            },
            scheduleReverseGeocode(lat, lng) {
                if (this._geoTimer) {
                    clearTimeout(this._geoTimer);
                }
                if (!this.isOnline) {
                    return;
                }
                this._geoSeq = (this._geoSeq || 0) + 1;
                const seq = this._geoSeq;
                this.resolvingLocation = true;
                this._geoTimer = setTimeout(async () => {
                    try {
                        const url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat='
                            + encodeURIComponent(lat.toFixed(6))
                            + '&lon=' + encodeURIComponent(lng.toFixed(6))
                            + '&accept-language=id';
                        const resp = await fetch(url, { headers: { Accept: 'application/json' } });
                        if (!resp.ok) throw new Error('Reverse geocode failed');
                        const data = await resp.json();
                        if (seq === this._geoSeq && data && data.display_name) {
                            this.pinLocationAddress = String(data.display_name).slice(0, 255);
                        }
                    } catch (err) {
                        if (seq === this._geoSeq) {
                            this.pinLocationAddress = '';
                        }
                    } finally {
                        if (seq === this._geoSeq) {
                            this.resolvingLocation = false;
                        }
                    }
                }, 350);
            },
            resetPinToGps() {
                if (!this.gpsCoords) return;
                this.setPinCoords(this.gpsCoords.lat, this.gpsCoords.lng, false);
            },
            updateMapLayers() {
                if (!this._map || typeof window.L === 'undefined') return;

                if (this._branchMarker) {
                    this._map.removeLayer(this._branchMarker);
                    this._branchMarker = null;
                }
                if (this._branchCircle) {
                    this._map.removeLayer(this._branchCircle);
                    this._branchCircle = null;
                }

                const points = [];
                const branch = this.selectedBranch;
                if (branch && branch.latitude !== null && branch.longitude !== null) {
                    const bLat = Number(branch.latitude);
                    const bLng = Number(branch.longitude);
                    points.push([bLat, bLng]);

                    this._branchMarker = L.circleMarker([bLat, bLng], {
                        radius: 8,
                        color: '#0369a1',
                        fillColor: '#0284c7',
                        fillOpacity: 0.9,
                        weight: 2,
                    })
                        .bindPopup('<strong>Branch:</strong> ' + branch.name)
                        .addTo(this._map);

                    const radius = Number(branch.forca_distance || 0);
                    if (radius > 0) {
                        this._branchCircle = L.circle([bLat, bLng], {
                            radius,
                            color: '#0284c7',
                            fillColor: '#38bdf8',
                            fillOpacity: 0.15,
                            weight: 1.5,
                        }).addTo(this._map);
                    }
                }

                if (this.pinCoords) {
                    const pLat = this.pinCoords.lat;
                    const pLng = this.pinCoords.lng;
                    points.push([pLat, pLng]);

                    if (!this._userMarker) {
                        this._userMarker = L.marker([pLat, pLng], {
                            draggable: true,
                        }).addTo(this._map);

                        this._userMarker.on('dragend', () => {
                            const pos = this._userMarker.getLatLng();
                            this.setPinCoords(pos.lat, pos.lng, true);
                        });
                    } else {
                        this._userMarker.setLatLng([pLat, pLng]);
                    }

                    this._userMarker.bindPopup(
                        this.pinModified ? 'Pin Maps Lokasi Anda' : 'Lokasi GPS Perangkat'
                    );
                }

                if (points.length === 1) {
                    this._map.setView(points[0], 16);
                } else if (points.length >= 2) {
                    this._map.fitBounds(points, { padding: [45, 45], maxZoom: 17 });
                }
            },
            captureGpsLocation() {
                if (this.gettingLocation) return;
                this.gpsError = '';

                if (!('geolocation' in navigator)) {
                    this.gpsError = 'Browser atau perangkat tidak mendukung Geolocation.';
                    return;
                }

                this.gettingLocation = true;
                navigator.geolocation.getCurrentPosition(
                    (position) => {
                        this.gettingLocation = false;
                        const lat = position.coords.latitude;
                        const lng = position.coords.longitude;
                        this.gpsAccuracy = position.coords.accuracy;
                        this.gpsCoords = { lat, lng };
                        this.setPinCoords(lat, lng, false);
                    },
                    (err) => {
                        this.gettingLocation = false;
                        if (err.code === 1) {
                            this.gpsError = 'Izin lokasi ditolak. Aktifkan izin GPS atau klik titik pada Pin Maps.';
                        } else if (err.code === 2) {
                            this.gpsError = 'Lokasi GPS tidak tersedia saat ini. Pastikan GPS perangkat aktif.';
                        } else if (err.code === 3) {
                            this.gpsError = 'Waktu pengambilan lokasi GPS habis. Coba ulangi lagi.';
                        } else {
                            this.gpsError = 'Gagal mengambil koordinat GPS perangkat.';
                        }
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 15000,
                        maximumAge: 0,
                    }
                );
            },
            openConfirmModal(action) {
                this.attendanceError = '';
                if (!this.canSubmitAttendance) return;
                this.confirmAction = action;
            },
            async submitAttendance() {
                if (this.submittingAttendance || !this.confirmAction || !this.selectedBranch || !this.pinCoords) {
                    return;
                }

                this.submittingAttendance = true;
                this.attendanceError = '';
                this.transactionResult = null;

                try {
                    const res = await window.HackAttend.request('api/attendance.php', {
                        method: 'POST',
                        body: {
                            status: this.confirmAction,
                            forca_branch_id: this.selectedBranch.forca_branch_id,
                            latitude: this.pinCoords.lat,
                            longitude: this.pinCoords.lng,
                            forca_location: this.pinLocationAddress || this.selectedBranch.name || '',
                            forca_devicemodel: this.deviceModelInput,
                        },
                    });

                    this.transactionMessage = res.message || 'Transaksi absensi berhasil.';
                    this.transactionResult = res.transaction || null;
                    if (res.today_status) {
                        this.todayStatus = res.today_status;
                    }
                    this.confirmAction = null;
                    await this.fetchRecentHistory();
                } catch (err) {
                    this.attendanceError = err.message || 'Gagal mengirim transaksi absensi.';
                    if (err.payload && err.payload.today_status) {
                        this.todayStatus = err.payload.today_status;
                    }
                    this.confirmAction = null;
                } finally {
                    this.submittingAttendance = false;
                }
            },
        },
    }).mount('#dashboard-app');
})();

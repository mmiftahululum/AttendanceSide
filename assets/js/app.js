(function () {
    'use strict';

    const baseMeta = document.querySelector('meta[name="app-base"]');
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');

    const basePath = baseMeta ? baseMeta.getAttribute('content').replace(/\/+$/, '') : '';
    let csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    let deferredInstallPrompt = null;
    const installListeners = new Set();

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferredInstallPrompt = event;
        installListeners.forEach((cb) => cb(true));
    });

    window.addEventListener('appinstalled', () => {
        deferredInstallPrompt = null;
        installListeners.forEach((cb) => cb(false));
    });

    function url(path) {
        const clean = String(path || '').replace(/^\/+/, '');
        if (!clean) {
            return basePath ? basePath + '/' : '/';
        }
        return (basePath || '') + '/' + clean;
    }

    async function request(path, options) {
        const opts = Object.assign({ method: 'GET' }, options || {});
        const headers = Object.assign({
            Accept: 'application/json',
        }, opts.headers || {});

        if (opts.method.toUpperCase() !== 'GET') {
            headers['Content-Type'] = 'application/json';
            if (csrfToken) {
                headers['X-CSRF-Token'] = csrfToken;
            }
        }

        const fetchOpts = {
            method: opts.method,
            headers,
            credentials: 'same-origin',
            cache: 'no-store',
        };

        if (opts.body !== undefined) {
            fetchOpts.body = JSON.stringify(opts.body);
        }

        const response = await fetch(url(path), fetchOpts);
        let data = null;
        try {
            data = await response.json();
        } catch (err) {
            data = null;
        }

        if (response.status === 401 && (!opts.skipAuthRedirect)) {
            window.location.href = url('login.php');
            throw new Error((data && data.message) || 'Sesi login telah berakhir.');
        }

        if (!response.ok || (data && data.success === false)) {
            const msg = (data && data.message) ? data.message : 'Permintaan gagal diproses (' + response.status + ').';
            const error = new Error(msg);
            error.status = response.status;
            error.payload = data;
            throw error;
        }

        if (data && data.csrf_token) {
            csrfToken = data.csrf_token;
        }

        return data || {};
    }

    function haversineMeters(lat1, lon1, lat2, lon2) {
        const R = 6371000;
        const toRad = (deg) => (deg * Math.PI) / 180;
        const dLat = toRad(lat2 - lat1);
        const dLon = toRad(lon2 - lon1);
        const a = Math.sin(dLat / 2) * Math.sin(dLat / 2)
            + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2))
            * Math.sin(dLon / 2) * Math.sin(dLon / 2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
        return R * c;
    }

    async function logout() {
        try {
            const res = await request('api/logout.php', { method: 'POST', body: {}, skipAuthRedirect: true });
            window.location.href = (res && res.redirect) ? res.redirect : url('login.php');
        } catch (err) {
            window.location.href = url('login.php');
        }
    }

    function onInstallAvailabilityChange(cb) {
        installListeners.add(cb);
        cb(Boolean(deferredInstallPrompt));
        return () => installListeners.delete(cb);
    }

    async function promptInstall() {
        if (!deferredInstallPrompt) {
            return false;
        }
        deferredInstallPrompt.prompt();
        const choice = await deferredInstallPrompt.userChoice;
        deferredInstallPrompt = null;
        installListeners.forEach((cb) => cb(false));
        return choice && choice.outcome === 'accepted';
    }

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register(url('service-worker.js')).catch(() => {
                // Abaikan jika browser membatasi SW pada lingkungan non-HTTPS non-localhost.
            });
        });
    }

    window.HackAttend = {
        url,
        request,
        logout,
        haversineMeters,
        onInstallAvailabilityChange,
        promptInstall,
    };
})();

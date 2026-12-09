/**
 * Environment Variables Injector
 * Priority: meta tag > localStorage > auto-detect by hostname
 *
 * Usage: Include BEFORE assets/config.js
 * <script src="assets/env-loader.js"></script>
 * <script src="assets/config.js"></script>
 *
 * To set API URL at runtime without rebuilding:
 *   localStorage.setItem('API_URL', 'https://your-backend.com/api')
 *   location.reload()
 */

(function () {
    window.ENV = window.ENV || {};

    // 1. Meta tag override (highest priority, set at build time)
    // <meta name="api-url" content="https://your-backend.com/api">
    const metaApiUrl = document.querySelector('meta[name="api-url"]')?.content;
    if (metaApiUrl) window.ENV.API_URL = metaApiUrl;

    const metaAppEnv = document.querySelector('meta[name="app-env"]')?.content;
    if (metaAppEnv) window.ENV.APP_ENV = metaAppEnv;

    // 2. localStorage override (runtime override for testing)
    const storedApiUrl = localStorage.getItem('API_URL');
    if (storedApiUrl) window.ENV.API_URL = storedApiUrl;

    const storedAppEnv = localStorage.getItem('APP_ENV');
    if (storedAppEnv) window.ENV.APP_ENV = storedAppEnv;

    // 3. Auto-detect by hostname if not already set
    if (!window.ENV.API_URL) {
        const hostname = window.location.hostname;
        const isLocal = hostname === 'localhost' || hostname === '127.0.0.1';

        if (isLocal) {
            // XAMPP local development
            window.ENV.API_URL = 'http://localhost/QLBA/api';
            window.ENV.APP_ENV = window.ENV.APP_ENV || 'development';
        } else {
            // Production: VITE_API_URL phải được set trong Vercel dashboard
            // Settings → Environment Variables → VITE_API_URL = https://your-php-host/api
            window.ENV.API_URL = '/api';
            window.ENV.APP_ENV = window.ENV.APP_ENV || 'production';
        }
    }

    window.ENV.APP_NAME = window.ENV.APP_NAME || 'Hệ Thống Quản Lý Bếp Ăn CPC1';

    if (window.ENV.APP_ENV === 'development') {
        console.log('[ENV] API_URL:', window.ENV.API_URL, '| ENV:', window.ENV.APP_ENV);
    }
})();

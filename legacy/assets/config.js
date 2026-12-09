/**
 * Frontend API Configuration
 * Loads API URL from environment variables or uses defaults
 */

// ============================================
// Environment Configuration Loader
// ============================================
class AppConfig {
    // Get API URL — env-loader.js đã resolve đúng URL theo hostname
    static get apiUrl() {
        return (window.ENV?.API_URL || 'http://localhost/QLBA/api').replace(/\/$/, '');
    }

    // Get API timeout
    static get apiTimeout() {
        return parseInt(localStorage.getItem('API_TIMEOUT') || 30000);
    }

    // Get environment
    static get environment() {
        return window.ENV?.APP_ENV || window.ENV?.VITE_APP_ENV || 'development';
    }

    // Get app name
    static get appName() {
        return window.ENV?.APP_NAME || window.ENV?.VITE_APP_NAME || 'Hệ Thống Quản Lý Bếp Ăn';
    }

    // Allow runtime configuration
    static setApiUrl(url) {
        localStorage.setItem('API_URL', url);
    }

    static setConfig(config) {
        if (config.apiUrl) localStorage.setItem('API_URL', config.apiUrl);
        if (config.apiTimeout) localStorage.setItem('API_TIMEOUT', config.apiTimeout);
    }
}

// ============================================
// Global API Call Helper
// ============================================
async function apiCall(endpoint, options = {}) {
    const baseUrl = AppConfig.apiUrl;
    const url = endpoint.startsWith('http') 
        ? endpoint 
        : `${baseUrl}/${endpoint}`.replace(/\/+/g, '/').replace(':/', '://');
    
    const method = options.method || 'GET';
    const timeout = options.timeout || AppConfig.apiTimeout;

    const fetchOptions = {
        method,
        credentials: 'include', // Include cookies for authentication
        headers: {
            'Content-Type': 'application/json',
            ...options.headers
        }
    };

    if (options.body && method !== 'GET') {
        fetchOptions.body = JSON.stringify(options.body);
    }

    // Timeout handler
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);

    try {
        const response = await fetch(url, {
            ...fetchOptions,
            signal: controller.signal
        });
        clearTimeout(timeoutId);

        // Parse response
        const data = await response.json().catch(() => ({ status: 'error', message: 'Invalid JSON response' }));

        // Handle API errors
        if (!response.ok && data.status !== 'success') {
            console.error(`API Error (${response.status}):`, data.message || response.statusText);
        }

        return data;
    } catch (error) {
        clearTimeout(timeoutId);
        
        // Timeout error
        if (error.name === 'AbortError') {
            return { status: 'error', message: `Request timeout after ${timeout}ms` };
        }

        // Network error
        console.error('API Call Error:', error);
        return { status: 'error', message: error.message };
    }
}

// ============================================
// Initialize Configuration
// ============================================
// Log configuration on page load (dev only)
if (AppConfig.environment === 'development') {
    console.log('🔧 API Configuration:', {
        apiUrl: AppConfig.apiUrl,
        environment: AppConfig.environment,
        appName: AppConfig.appName
    });
}

// ============================================
// Export to Global Scope
// ============================================
window.AppConfig = AppConfig;
window.apiCall = apiCall;

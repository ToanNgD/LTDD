<?php
/**
 * QLBA Backend API Entry Point
 * Used for Cloud Run / Google Cloud deployment
 * Routes all /api/* requests to respective PHP files
 */

// ============================================
// CORS Headers for Cross-Origin Requests
// ============================================
$allowed_origins = [
    'https://yourdomain.vercel.app',      // Production frontend
    'https://yourdomain.com',              // Custom domain
    'https://www.yourdomain.com',
    'http://localhost:3000',               // Local frontend dev
    'http://localhost:8080',               // Local testing
];

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

// Allow CORS if origin is in whitelist
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
}

// Preflight request handling
if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS, PATCH');
    header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
    header('Access-Control-Max-Age: 86400');
    http_response_code(200);
    exit();
}

// ============================================
// Load Configuration
// ============================================
require_once __DIR__ . '/../api/config.php';

// ============================================
// Route API Requests
// ============================================
$request_uri = $_SERVER['REQUEST_URI'];

// Remove domain and /api prefix
$request_path = preg_replace('#^/api/|^/|\.php$#', '', $request_uri);
$request_path = trim($request_path, '/');

// Map request to PHP file
$api_file = __DIR__ . '/../api/' . $request_path . '.php';

// Debug mode (only in development)
if (getenv('APP_DEBUG') === 'true') {
    error_log("Request: $request_uri -> File: $api_file");
}

// Check if file exists and is in api/ directory
if (file_exists($api_file) && strpos(realpath($api_file), realpath(__DIR__ . '/../api/')) === 0) {
    include $api_file;
} else {
    http_response_code(404);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode([
        'status' => 'error',
        'message' => 'API endpoint not found: ' . $request_path,
        'debug' => getenv('APP_DEBUG') === 'true' ? [
            'uri' => $request_uri,
            'path' => $request_path,
            'file' => $api_file,
            'exists' => file_exists($api_file)
        ] : null
    ]);
}
?>

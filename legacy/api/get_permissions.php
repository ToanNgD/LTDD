<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['admin']);

try {
    $conn->exec("CREATE TABLE IF NOT EXISTS role_permissions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        role VARCHAR(50) NOT NULL,
        module VARCHAR(100) NOT NULL,
        can_view TINYINT(1) NOT NULL DEFAULT 0,
        can_create TINYINT(1) NOT NULL DEFAULT 0,
        can_edit TINYINT(1) NOT NULL DEFAULT 0,
        can_delete TINYINT(1) NOT NULL DEFAULT 0,
        can_export TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY unique_role_module (role, module)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $rows = $conn->query("SELECT role, module, can_view, can_create, can_edit, can_delete, can_export FROM role_permissions ORDER BY role, module")->fetchAll(PDO::FETCH_ASSOC);

    // Convert to keyed map: [role][module] = permissions
    $data = [];
    foreach ($rows as $r) {
        $data[$r['role']][$r['module']] = [
            'can_view'   => (int)$r['can_view'],
            'can_create' => (int)$r['can_create'],
            'can_edit'   => (int)$r['can_edit'],
            'can_delete' => (int)$r['can_delete'],
            'can_export' => (int)$r['can_export'],
        ];
    }

    echo json_encode(['status' => 'success', 'data' => $data]);
} catch (Exception $e) {
    logError('get_permissions error', ['error' => $e->getMessage()]);
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống']);
}

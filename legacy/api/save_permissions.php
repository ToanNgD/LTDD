<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['admin']);

$input = json_decode(file_get_contents('php://input'), true);
if (empty($input['permissions']) || !is_array($input['permissions'])) {
    echo json_encode(['status' => 'error', 'message' => 'Dữ liệu không hợp lệ']);
    exit;
}

$allowedRoles   = ['admin', 'employee', 'kitchen_staff'];
$allowedModules = ['users', 'meals', 'menu', 'finance', 'suppliers', 'reports', 'notices', 'transactions'];
$permKeys       = ['can_view', 'can_create', 'can_edit', 'can_delete', 'can_export'];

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

    $stmt = $conn->prepare(
        "INSERT INTO role_permissions (role, module, can_view, can_create, can_edit, can_delete, can_export)
         VALUES (?, ?, ?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
           can_view=VALUES(can_view), can_create=VALUES(can_create),
           can_edit=VALUES(can_edit), can_delete=VALUES(can_delete),
           can_export=VALUES(can_export), updated_at=NOW()"
    );

    $conn->beginTransaction();
    foreach ($input['permissions'] as $perm) {
        $role   = $perm['role']   ?? '';
        $module = $perm['module'] ?? '';
        if (!in_array($role, $allowedRoles, true) || !in_array($module, $allowedModules, true)) {
            continue;
        }
        $stmt->execute([
            $role, $module,
            (int)($perm['can_view']   ?? 0),
            (int)($perm['can_create'] ?? 0),
            (int)($perm['can_edit']   ?? 0),
            (int)($perm['can_delete'] ?? 0),
            (int)($perm['can_export'] ?? 0),
        ]);
    }
    $conn->commit();

    echo json_encode(['status' => 'success', 'message' => 'Đã lưu phân quyền thành công']);
} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    logError('save_permissions error', ['error' => $e->getMessage()]);
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống: ' . $e->getMessage()]);
}

<?php
/**
 * API: my_permissions
 * Returns the permission matrix for the current user's role.
 * Admin always receives full access (all 1s).
 * Other roles return DB values; missing module rows default to all-allowed (backward compat).
 */
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();

$role = current_role();
if (!$role || !current_user_id()) {
    echo json_encode(['status' => 'error', 'message' => 'Chưa đăng nhập']);
    exit;
}

$modules = ['users', 'meals', 'menu', 'finance', 'transactions', 'suppliers', 'reports', 'notices'];
$fullAccess = ['can_view' => 1, 'can_create' => 1, 'can_edit' => 1, 'can_delete' => 1, 'can_export' => 1];

if ($role === 'admin') {
    $perms = [];
    foreach ($modules as $m) $perms[$m] = $fullAccess;
    echo json_encode(['status' => 'success', 'role' => $role, 'permissions' => $perms]);
    exit;
}

try {
    $stmt = $conn->prepare(
        "SELECT module, can_view, can_create, can_edit, can_delete, can_export
         FROM role_permissions WHERE role = ?"
    );
    $stmt->execute([$role]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Index by module; modules without a row default to full access (backward compat)
    $perms = [];
    foreach ($rows as $r) {
        $perms[$r['module']] = [
            'can_view'   => (int)$r['can_view'],
            'can_create' => (int)$r['can_create'],
            'can_edit'   => (int)$r['can_edit'],
            'can_delete' => (int)$r['can_delete'],
            'can_export' => (int)$r['can_export'],
        ];
    }

    // kitchen_staff must always be able to create/edit menus — it is their core function.
    // Date-range constraints are enforced in the UI; can_create=0 in DB is a misconfiguration.
    if ($role === 'kitchen_staff') {
        if (!isset($perms['menu'])) {
            $perms['menu'] = $fullAccess;
        } else {
            $perms['menu']['can_view']   = 1;
            $perms['menu']['can_create'] = 1;
            $perms['menu']['can_edit']   = 1;
        }
    }

    echo json_encode(['status' => 'success', 'role' => $role, 'permissions' => $perms]);
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi hệ thống']);
}

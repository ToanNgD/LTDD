<?php
require_once 'config.php';
require_once 'auth.php';
require_role(['admin']);

$input  = json_decode(file_get_contents('php://input'), true);
$menuId = isset($input['menu_id']) ? intval($input['menu_id']) : 0;

if ($menuId <= 0) {
    echo json_encode(["status" => "error", "message" => "Menu ID không hợp lệ."]);
    exit();
}

try {
    $stmt = $conn->prepare("SELECT id, menu_date, is_expired FROM daily_menu WHERE id = ?");
    $stmt->execute([$menuId]);
    $menu = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$menu) {
        echo json_encode(["status" => "error", "message" => "Không tìm thấy thực đơn."]);
        exit();
    }

    $conn->prepare("DELETE FROM daily_menu WHERE id = ?")->execute([$menuId]);

    echo json_encode([
        "status"  => "success",
        "message" => "Đã xóa thực đơn ngày " . date('d/m/Y', strtotime($menu['menu_date'])) . ".",
    ]);
} catch (PDOException $e) {
    echo json_encode(["status" => "error", "message" => "Lỗi CSDL: " . $e->getMessage()]);
}
?>

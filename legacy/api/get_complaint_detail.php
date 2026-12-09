<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    echo json_encode(['status' => 'error', 'message' => 'ID khong hop le']);
    exit;
}

try {
    $stmt = $conn->prepare("
        SELECT
            c.id,
            c.user_id,
            c.meal_date,
            c.complaint_type,
            c.content AS description,
            c.evidence_images,
            c.status,
            c.admin_note AS response_note,
            c.created_at AS created_date,
            c.updated_at AS resolved_date,
            COALESCE(s.full_name, u.name) AS employee_name,
            COALESCE(s.student_id_no, '') AS employee_id,
            COALESCE(s.department, '') AS department
        FROM meal_complaints c
        JOIN users u ON c.user_id = u.id
        LEFT JOIN students s ON s.user_id = u.id
        WHERE c.id = ?
    ");
    $stmt->execute([$id]);
    $complaint = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {
        echo json_encode(['status' => 'error', 'message' => 'Khong tim thay khieu nai']);
        exit;
    }

    $images = [];
    if (!empty($complaint['evidence_images'])) {
        $decoded = json_decode($complaint['evidence_images'], true);
        if (is_array($decoded)) {
            $images = array_values(array_filter($decoded, fn($v) => is_string($v) && $v !== ''));
        }
    }
    $complaint['images'] = $images;
    unset($complaint['evidence_images']);

    echo json_encode(['status' => 'success', 'data' => $complaint]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Loi: ' . $e->getMessage()]);
}
?>

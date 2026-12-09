<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);

$data = json_decode(file_get_contents('php://input'), true);
$complaint_id = intval($data['complaint_id'] ?? 0);
$status = trim($data['status'] ?? '');
$response_note = trim($data['response_note'] ?? '');

$allowed = ['in_progress', 'resolved', 'rejected'];
if ($complaint_id <= 0 || !in_array($status, $allowed, true)) {
    echo json_encode(['status' => 'error', 'message' => 'Dữ liệu không hợp lệ.']);
    exit;
}

try {
    // Fetch complaint owner before updating
    $infoStmt = $conn->prepare("SELECT user_id, meal_date FROM meal_complaints WHERE id = ? LIMIT 1");
    $infoStmt->execute([$complaint_id]);
    $complaint = $infoStmt->fetch(PDO::FETCH_ASSOC);

    if (!$complaint) {
        echo json_encode(['status' => 'error', 'message' => 'Không tìm thấy khiếu nại.']);
        exit;
    }

    $stmt = $conn->prepare("UPDATE meal_complaints SET status = ?, admin_note = ?, updated_at = NOW() WHERE id = ?");
    $stmt->execute([$status, $response_note, $complaint_id]);

    // Push notification to the employee so they see it immediately in their notification bar
    if ($status !== 'in_progress') {
        $statusLabel = $status === 'resolved' ? 'đã được giải quyết' : 'bị từ chối';
        $noteSnippet = $response_note ? (' — ' . mb_substr($response_note, 0, 80)) : '';
        try {
            $notifStmt = $conn->prepare(
                "INSERT INTO notifications (user_id, type, title, message, is_read, created_at)
                 VALUES (?, 'complaint_resolved', ?, ?, 0, NOW())"
            );
            $notifStmt->execute([
                $complaint['user_id'],
                'Khiếu nại suất ăn ' . $statusLabel,
                'Khiếu nại ngày ' . ($complaint['meal_date'] ?? '') . ' của bạn ' . $statusLabel . $noteSnippet . '.',
            ]);
        } catch (PDOException $ignored) {
            // notifications table may not exist; employee still sees update via polling
        }
    }

    echo json_encode(['status' => 'success', 'message' => 'Đã cập nhật xử lý khiếu nại.']);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Lỗi: ' . $e->getMessage()]);
}
?>

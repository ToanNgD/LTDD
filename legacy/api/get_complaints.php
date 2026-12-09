<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin']);

try {
    $status = isset($_GET['status']) ? trim($_GET['status']) : 'all';
    $complaintType = isset($_GET['complaint_type']) ? trim($_GET['complaint_type']) : 'all';
    $search = isset($_GET['search']) ? trim($_GET['search']) : '';
    $page = max(1, intval($_GET['page'] ?? 1));
    $limit = max(5, min(500, intval($_GET['limit'] ?? 10)));
    $offset = ($page - 1) * $limit;

    $where = [];
    $params = [];
    if ($status !== 'all' && $status !== '') {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    if ($complaintType !== 'all' && $complaintType !== '') {
        $where[] = 'c.complaint_type = ?';
        $params[] = $complaintType;
    }
    if ($search !== '') {
        $where[] = '(s.full_name LIKE ? OR s.student_id_no LIKE ? OR c.content LIKE ?)';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }

    $whereSql = $where ? (' WHERE ' . implode(' AND ', $where)) : '';

    $countStmt = $conn->prepare("SELECT COUNT(*) FROM meal_complaints c
        JOIN users u ON c.user_id = u.id
        LEFT JOIN students s ON s.user_id = u.id" . $whereSql);
    $countStmt->execute($params);
    $total = intval($countStmt->fetchColumn());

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
            COALESCE(s.full_name, u.name) AS employee_name,
            COALESCE(s.student_id_no, '') AS employee_id,
            COALESCE(s.department, '') AS department
        FROM meal_complaints c
        JOIN users u ON c.user_id = u.id
        LEFT JOIN students s ON s.user_id = u.id" . $whereSql . "
        ORDER BY c.created_at DESC
        LIMIT ? OFFSET ?
    ");
    foreach ($params as $index => $value) {
        $stmt->bindValue($index + 1, $value);
    }
    $stmt->bindValue(count($params) + 1, $limit, PDO::PARAM_INT);
    $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
    $stmt->execute();
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($data as &$row) {
        $images = [];
        if (!empty($row['evidence_images'])) {
            $decoded = json_decode($row['evidence_images'], true);
            if (is_array($decoded)) {
                $images = array_values(array_filter($decoded, fn($v) => is_string($v) && $v !== ''));
            }
        }
        $row['image_count'] = count($images);
        unset($row['evidence_images']);
    }
    unset($row);

    echo json_encode(['status' => 'success', 'data' => $data, 'pagination' => [
        'page' => $page,
        'limit' => $limit,
        'total' => $total,
        'total_pages' => max(1, (int)ceil($total / $limit))
    ]]);
} catch (PDOException $e) {
    echo json_encode(['status' => 'error', 'message' => 'Loi: ' . $e->getMessage()]);
}
?>

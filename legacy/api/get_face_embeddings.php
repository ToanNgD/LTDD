<?php
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

function parse_embedding($raw)
{
    if ($raw === null) {
        return null;
    }

    if (is_array($raw)) {
        return $raw;
    }

    $raw = trim((string)$raw);
    if ($raw === '') {
        return null;
    }

    $decoded = json_decode($raw, true);
    if (is_array($decoded)) {
        return $decoded;
    }

    if (strpos($raw, ',') !== false) {
        $parts = array_map('trim', explode(',', $raw));
        $vals = [];
        foreach ($parts as $p) {
            if ($p === '') {
                continue;
            }
            $vals[] = floatval($p);
        }
        return $vals;
    }

    return null;
}

// Handles both flat embeddings and array-of-arrays from user_face_data.face_encodings.
// Returns a single representative flat embedding.
function extract_single_embedding($raw): ?array
{
    $parsed = parse_embedding($raw);
    if (!is_array($parsed) || empty($parsed)) {
        return null;
    }

    // Array of embeddings format [[vec1], [vec2], ...]
    if (isset($parsed[0]) && is_array($parsed[0])) {
        $parsed = $parsed[0];
    }

    return array_map('floatval', $parsed);
}

function get_rows_from_query($conn, $sql)
{
    try {
        $stmt = $conn->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

$source_rows = [];

$queries = [
    // Primary: user_face_data is where register_face.php actually writes
    "SELECT s.student_id_no AS employee_id, s.full_name AS name, s.department,
            ufd.face_encodings AS embedding
     FROM user_face_data ufd
     JOIN users u ON u.id = ufd.user_id
     LEFT JOIN students s ON s.user_id = u.id
     WHERE ufd.face_encodings IS NOT NULL AND u.is_approved = 1 AND u.is_blocked = 0",

    // Fallbacks: legacy face_embeddings table
    "SELECT s.student_id_no AS employee_id, s.full_name AS name, s.department,
            fe.embedding_json AS embedding
     FROM face_embeddings fe
     JOIN students s ON s.user_id = fe.user_id
         WHERE fe.embedding_json IS NOT NULL AND (fe.is_active = 1 OR fe.is_active IS NULL)",

    "SELECT s.student_id_no AS employee_id, s.full_name AS name, s.department,
            fe.embedding AS embedding
     FROM face_embeddings fe
     JOIN students s ON s.user_id = fe.user_id
         WHERE fe.embedding IS NOT NULL AND (fe.is_active = 1 OR fe.is_active IS NULL)",

    "SELECT s.student_id_no AS employee_id, s.full_name AS name, s.department,
            s.face_embedding AS embedding
     FROM students s
     WHERE s.face_embedding IS NOT NULL"
];

foreach ($queries as $sql) {
    $rows = get_rows_from_query($conn, $sql);
    if (!empty($rows)) {
        $source_rows = $rows;
        break;
    }
}

$result = [];
foreach ($source_rows as $row) {
    $embedding = extract_single_embedding($row['embedding'] ?? null);
    if (!$embedding || count($embedding) < 64) {
        continue;
    }

    $result[] = [
        'employee_id' => (string)($row['employee_id'] ?? ''),
        'name' => (string)($row['name'] ?? ''),
        'department' => (string)($row['department'] ?? '-'),
        'embedding' => $embedding
    ];
}

echo json_encode($result);
?>
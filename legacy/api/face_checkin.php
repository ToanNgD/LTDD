<?php
require_once 'config.php';
require_once 'auth.php';
start_session_if_needed();
require_role(['kitchen_staff', 'admin', 'employee']);

$input = json_decode(file_get_contents('php://input'), true);
$employee_id    = isset($input['employee_id'])  ? trim($input['employee_id'])   : '';
$direct_user_id = isset($input['user_id'])      ? intval($input['user_id'])     : 0;
$meal_date      = isset($input['meal_date'])    ? trim($input['meal_date'])     : date('Y-m-d');
$shift          = isset($input['shift'])        ? trim($input['shift'])         : 'lunch';
$is_manual      = !empty($input['is_manual'])   ? 1 : 0;
$force_walkin   = !empty($input['force_walkin'])? 1 : 0; // nhà bếp xác nhận cho phép vào ca
$RATE_LIMIT_SECONDS = 5;

if ($employee_id === '' && $direct_user_id === 0) {
    echo json_encode(["status" => "error", "message" => "Employee ID is required"]);
    exit();
}

try {
    $today = date('Y-m-d');
    if ($meal_date !== $today) {
        echo json_encode(["status" => "error", "message" => "Chỉ hỗ trợ check-in cho ngày hiện tại."]);
        exit();
    }

    // ── Lookup employee ──────────────────────────────────────────────
    $employee = null;
    if ($employee_id !== '') {
        $stmt = $conn->prepare("SELECT user_id, full_name, student_id_no, department FROM students WHERE student_id_no = ?");
        $stmt->execute([$employee_id]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$employee && $direct_user_id > 0) {
        $stmt = $conn->prepare("SELECT user_id, full_name, student_id_no, department FROM students WHERE user_id = ?");
        $stmt->execute([$direct_user_id]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$employee && $employee_id !== '' && ctype_digit($employee_id)) {
        $stmt = $conn->prepare("SELECT user_id, full_name, student_id_no, department FROM students WHERE user_id = ?");
        $stmt->execute([intval($employee_id)]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    if (!$employee) {
        echo json_encode(["status" => "error", "message" => "Không tìm thấy nhân viên."]);
        exit();
    }

    $target_user_id = intval($employee['user_id']);
    $check_in_time  = date('Y-m-d H:i:s');

    // ── Ensure check_in_time column exists (DATETIME) ───────────────
    try { $conn->query("SELECT check_in_time FROM meal_attendance LIMIT 0"); }
    catch (PDOException $e) {
        try { $conn->exec("ALTER TABLE meal_attendance ADD COLUMN check_in_time DATETIME NULL"); } catch (PDOException $e2) {}
    }

    $conn->beginTransaction();

    // Fetch existing meal record (any meal_type match)
    $shift_sql = $shift !== 'all' ? "(meal_type = ? OR meal_type = 'both')" : "1=1";
    $params    = $shift !== 'all' ? [$target_user_id, $meal_date, $shift] : [$target_user_id, $meal_date];
    $stmt = $conn->prepare("SELECT id, status, is_active, check_in_time
                            FROM meal_attendance
                            WHERE user_id = ? AND meal_date = ? AND $shift_sql
                            LIMIT 1 FOR UPDATE");
    $stmt->execute($params);
    $meal = $stmt->fetch(PDO::FETCH_ASSOC);

    // ── Already checked in? ──────────────────────────────────────────
    if ($meal && $meal['status'] === 'checked_in') {
        $lastCheckTs = !empty($meal['check_in_time']) ? strtotime($meal['check_in_time']) : 0;
        if ($lastCheckTs && (time() - $lastCheckTs) < $RATE_LIMIT_SECONDS) {
            $conn->rollBack();
            echo json_encode(["status" => "error", "message" => "Bạn thao tác quá nhanh, vui lòng thử lại sau vài giây."]);
            exit();
        }
        $conn->commit();
        echo json_encode([
            "status"       => "already_checkedin",
            "name"         => $employee['full_name'],
            "employee_id"  => $employee['student_id_no'],
            "department"   => $employee['department'] ?? '-',
            "check_in_time"=> $meal['check_in_time'] ?? $check_in_time,
            "message"      => "Nhân viên đã check-in trước đó."
        ]);
        exit();
    }

    $is_registered = $meal && in_array($meal['status'], ['registered'], true);

    // ── AUTO check-in: chỉ cho phép nếu đã đăng ký ──────────────────
    if (!$is_manual) {
        if (!$is_registered) {
            $conn->rollBack();
            // Trả về not_registered nhưng KHÔNG tạo record walk-in tự động
            echo json_encode([
                "status"      => "not_registered",
                "name"        => $employee['full_name'],
                "employee_id" => $employee['student_id_no'],
                "department"  => $employee['department'] ?? '-',
                "message"     => "Nhân viên chưa đăng ký suất ăn — không check-in tự động."
            ]);
            exit();
        }

        // Đã đăng ký → check-in, KHÔNG ghi vào meal_registration_history
        $stmt = $conn->prepare("UPDATE meal_attendance
                                SET status = 'checked_in', check_in_time = ?, is_active = 1
                                WHERE id = ?");
        $stmt->execute([$check_in_time, $meal['id']]);
        $conn->commit();

        echo json_encode([
            "status"       => "success",
            "name"         => $employee['full_name'],
            "employee_id"  => $employee['student_id_no'],
            "department"   => $employee['department'] ?? '-',
            "check_in_time"=> $check_in_time,
            "shift"        => $shift,
            "is_registered"=> 1,
            "message"      => "Check-in thành công cho suất đã đăng ký."
        ]);
        exit();
    }

    // ── MANUAL check-in ──────────────────────────────────────────────
    // Time window check (auto mode skips — camera timing is controlled externally)
    $SHIFT_OPEN  = ['lunch' => '11:30', 'dinner' => '17:30'];
    $SHIFT_CLOSE = ['lunch' => '12:30', 'dinner' => '18:30'];
    if (!$force_walkin && isset($SHIFT_OPEN[$shift])) {
        $now_dt   = new DateTime();
        $open_dt  = new DateTime($today . ' ' . $SHIFT_OPEN[$shift]);
        $close_dt = new DateTime($today . ' ' . $SHIFT_CLOSE[$shift]);
        $label    = $shift === 'lunch' ? 'ca trưa' : 'ca tối';
        if ($now_dt < $open_dt) {
            $conn->rollBack();
            echo json_encode([
                "status"       => "too_early",
                "message"      => "Chưa đến giờ check-in {$label} — mở cửa lúc {$SHIFT_OPEN[$shift]}.",
                "open_time"    => $SHIFT_OPEN[$shift],
                "name"         => $employee['full_name'],
                "employee_id"  => $employee['student_id_no'],
                "department"   => $employee['department'] ?? '-',
                "shift"        => $shift,
                "is_registered"=> $is_registered ? 1 : 0
            ]);
            exit();
        }
        if ($now_dt > $close_dt) {
            $conn->rollBack();
            echo json_encode([
                "status"       => "too_late",
                "message"      => "Đã qua giờ check-in {$label} (kết thúc lúc {$SHIFT_CLOSE[$shift]}).",
                "close_time"   => $SHIFT_CLOSE[$shift],
                "name"         => $employee['full_name'],
                "employee_id"  => $employee['student_id_no'],
                "department"   => $employee['department'] ?? '-',
                "shift"        => $shift,
                "is_registered"=> $is_registered ? 1 : 0
            ]);
            exit();
        }
    }

    if (!$is_registered && !$force_walkin) {
        // Chưa đăng ký, chưa có xác nhận → yêu cầu nhà bếp xác nhận
        $conn->rollBack();
        echo json_encode([
            "status"      => "not_registered",
            "name"        => $employee['full_name'],
            "employee_id" => $employee['student_id_no'],
            "department"  => $employee['department'] ?? '-',
            "meal_date"   => $meal_date,
            "shift"       => $shift,
            "message"     => "Nhân viên chưa đăng ký suất ăn hôm nay."
        ]);
        exit();
    }

    // Đã đăng ký HOẶC nhà bếp đã xác nhận walk-in → tiến hành check-in
    if ($meal) {
        $stmt = $conn->prepare("UPDATE meal_attendance
                                SET status = 'checked_in', check_in_time = ?, is_active = 1
                                WHERE id = ?");
        $stmt->execute([$check_in_time, $meal['id']]);
    } else {
        // Walk-in: tạo mới record phát sinh
        $stmt = $conn->prepare("INSERT INTO meal_attendance
                                (user_id, meal_date, meal_type, is_active, status, registration_time, check_in_time)
                                VALUES (?, ?, ?, 1, 'checked_in', NULL, ?)");
        $stmt->execute([$target_user_id, $meal_date, $shift, $check_in_time]);
    }

    // Ghi lịch sử cho manual check-in
    try {
        $stmt = $conn->prepare("INSERT INTO meal_registration_history
                                (user_id, meal_date, action, previous_status, new_status, reason, meal_type)
                                VALUES (?, ?, 'edited', ?, ?, ?, ?)");
        $stmt->execute([
            $target_user_id,
            $meal_date,
            $meal['status'] ?? 'none',
            $is_registered ? 'checked_in' : 'walk_in',
            ($force_walkin && !$is_registered ? 'Phát sinh - nhà bếp xác nhận' : 'Manual check-in') . ' lúc ' . substr($check_in_time, 11, 5),
            $shift
        ]);
    } catch (Exception $ignore) {}

    $conn->commit();

    echo json_encode([
        "status"       => "success",
        "name"         => $employee['full_name'],
        "employee_id"  => $employee['student_id_no'],
        "department"   => $employee['department'] ?? '-',
        "check_in_time"=> $check_in_time,
        "shift"        => $shift,
        "is_registered"=> $is_registered ? 1 : 0,
        "is_walkin"    => ($force_walkin && !$is_registered) ? 1 : 0,
        "message"      => $is_registered
            ? "Check-in thành công cho suất đã đăng ký."
            : "Đã ghi nhận suất phát sinh."
    ]);
} catch (Exception $e) {
    if ($conn->inTransaction()) $conn->rollBack();
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>

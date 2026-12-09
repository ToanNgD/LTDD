<?php
/**
 * API: Auto-mark No-Show
 * Purpose: Background task to mark registered meals as 'no_show' if check-in window closed
 * Run by: Cron job or triggered at login (employee + kitchen_staff dashboards)
 * Logic:
 *   - Past dates: always mark all 'registered' → 'no_show'
 *   - Today lunch  (meal_type='lunch'):         mark if current_time > 11:30 + grace
 *   - Today dinner (meal_type='dinner'|'both'): mark if current_time > 17:30 + grace
 */

require_once 'config.php';

$meal_times = [
    'lunch'  => '11:30',
    'dinner' => '17:30'
];

$NO_SHOW_GRACE_MINUTES = intval(getenv('NO_SHOW_GRACE_MINUTES') ?: 60);

try {
    $conn->beginTransaction();

    $today        = date('Y-m-d');
    $current_time = new DateTime();

    $lunch_cutoff  = (new DateTime($today . ' ' . $meal_times['lunch']))->modify("+{$NO_SHOW_GRACE_MINUTES} minutes");
    $dinner_cutoff = (new DateTime($today . ' ' . $meal_times['dinner']))->modify("+{$NO_SHOW_GRACE_MINUTES} minutes");

    $pastLunch  = ($current_time >= $lunch_cutoff);
    $pastDinner = ($current_time >= $dinner_cutoff);

    $ids_to_mark = [];

    // Past dates — always mark
    $stmt = $conn->prepare("SELECT ma.id, ma.user_id, ma.meal_date
                            FROM meal_attendance ma
                            WHERE ma.meal_date < ? AND ma.status = 'registered'");
    $stmt->execute([$today]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $ids_to_mark[] = $row;
    }

    // Today — per shift
    if ($pastLunch) {
        $stmt = $conn->prepare("SELECT ma.id, ma.user_id, ma.meal_date
                                FROM meal_attendance ma
                                WHERE ma.meal_date = ? AND ma.status = 'registered'
                                  AND ma.meal_type = 'lunch'");
        $stmt->execute([$today]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ids_to_mark[] = $row;
        }
    }

    if ($pastDinner) {
        $stmt = $conn->prepare("SELECT ma.id, ma.user_id, ma.meal_date
                                FROM meal_attendance ma
                                WHERE ma.meal_date = ? AND ma.status = 'registered'
                                  AND ma.meal_type IN ('dinner', 'both')");
        $stmt->execute([$today]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $ids_to_mark[] = $row;
        }
    }

    $no_show_count = 0;
    $upd = $conn->prepare("UPDATE meal_attendance SET status = 'no_show', is_active = 0 WHERE id = ?");
    $log = $conn->prepare("INSERT INTO meal_registration_history (user_id, meal_date, action, new_status, reason)
                           VALUES (?, ?, 'auto_cancelled', 'no_show', ?)");

    foreach ($ids_to_mark as $meal) {
        $upd->execute([$meal['id']]);
        $log->execute([
            $meal['user_id'],
            $meal['meal_date'],
            'Automatically marked no-show - check-in window closed'
        ]);
        $no_show_count++;
    }

    $conn->commit();

    echo json_encode([
        "status"               => "success",
        "message"              => "Auto no-show marking completed",
        "date"                 => $today,
        "no_show_marked_count" => $no_show_count,
        "lunch_cutoff"         => $lunch_cutoff->format('H:i'),
        "dinner_cutoff"        => $dinner_cutoff->format('H:i'),
        "past_lunch"           => $pastLunch,
        "past_dinner"          => $pastDinner,
        "timestamp"            => date('Y-m-d H:i:s')
    ]);

} catch (Exception $e) {
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    echo json_encode([
        "status"  => "error",
        "message" => $e->getMessage()
    ]);
}
?>

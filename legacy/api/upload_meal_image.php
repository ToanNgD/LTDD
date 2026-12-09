<?php
/**
 * Meal Image Upload Handler
 * Handles base64 image upload and storage
 */
require_once 'config.php';
require_once 'auth.php';

require_role(['kitchen_staff', 'admin']);

$input = json_decode(file_get_contents('php://input'), true);
$imageData = $input['image_data'] ?? ''; // base64 data URL
$mealDate = $input['meal_date'] ?? date('Y-m-d');
$shift = $input['shift'] ?? 'lunch'; // 'lunch' or 'dinner'

try {
    if (!$imageData) {
        echo json_encode(["status" => "error", "message" => "Không có ảnh được gửi"]);
        exit();
    }

    // Extract base64 from data URL
    if (preg_match('/^data:image\/(jpeg|jpg|png|gif);base64,(.*)$/', $imageData, $matches)) {
        $ext = $matches[1];
        $binaryData = base64_decode($matches[2], true);
        
        if ($binaryData === false) {
            echo json_encode(["status" => "error", "message" => "Dữ liệu ảnh không hợp lệ"]);
            exit();
        }
    } else {
        echo json_encode(["status" => "error", "message" => "Định dạng ảnh phải là data URL"]);
        exit();
    }

    // Create uploads directory if not exists
    $uploadsDir = __DIR__ . '/../uploads/meals';
    if (!is_dir($uploadsDir)) {
        mkdir($uploadsDir, 0755, true);
    }

    // Generate filename: menu_YYYY-MM-DD_lunch/dinner.jpg
    $filename = "menu_" . $mealDate . "_" . $shift . "." . $ext;
    $filepath = $uploadsDir . '/' . $filename;
    $relativeUrl = 'uploads/meals/' . $filename;

    // Save image
    if (file_put_contents($filepath, $binaryData) === false) {
        echo json_encode(["status" => "error", "message" => "Lỗi lưu ảnh trên server"]);
        exit();
    }

    // Update database
    $column = $shift === 'lunch' ? 'lunch_image_url' : 'dinner_image_url';
    $stmt = $conn->prepare("
        UPDATE daily_menu 
        SET $column = ? 
        WHERE menu_date = ?
    ");
    $stmt->execute([$relativeUrl, $mealDate]);

    echo json_encode([
        "status" => "success",
        "message" => "Ảnh được lưu thành công",
        "image_url" => $relativeUrl,
        "filename" => $filename
    ]);

} catch (Exception $e) {
    echo json_encode(["status" => "error", "message" => "Lỗi: " . $e->getMessage()]);
}
?>

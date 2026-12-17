<?php

namespace App\Support;

/** Tên tiếng Việt của các thao tác trên suất ăn (dùng cho lịch sử và chi tiết suất ăn). */
class MealActionLabels
{
    public static function label(string $action): string
    {
        return match ($action) {
            'register_meal' => 'Đăng ký',
            'cancel_meal' => 'Hủy suất',
            'undo_checkin' => 'Hoàn tác check-in (dữ liệu cũ)',
            'reissue_qr' => 'Cấp lại mã QR',
            'change_meal_date' => 'Đổi ngày ăn',
            'cancel_by_service_calendar' => 'Hủy do ngày không phục vụ',
            'cancel_after_meal_count_close', 'cancel_before_meal_count_close' => 'Hủy do khóa tài khoản',
            'qr_checkin' => 'Check-in bằng QR',
            'manual_checkin' => 'Check-in thủ công',
            'override_no_show' => 'Ghi đè No-show',
            'auto_no_show' => 'No-show',
            'accept_transfer', 'public_transfer_fifo_matched', 'waitlist_fifo_matched' => 'Nhận suất nhượng',
            'transfer_out' => 'Nhượng suất',
            'register_from_transfer', 'complete_transfer' => 'Nhận suất nhượng',
            'admin_override_register' => 'Admin cấp suất',
            'admin_override_cancel' => 'Admin hủy suất',
            'import_legacy_meal' => 'Lịch sử suất ăn cũ',
            default => str($action)->replace('_', ' ')->ucfirst()->toString(),
        };
    }
}

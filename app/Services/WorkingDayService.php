<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Ngày làm việc của công ty theo lịch phục vụ: mặc định thứ Hai đến thứ Bảy; Chủ nhật và các ngày Admin cấu hình
 * không phục vụ (ngày lễ, ngày nghỉ) không tính. Dùng cho hạn phản hồi và hạn đề xuất điều chỉnh thực đơn.
 * Ví dụ: ngày áp dụng 02/01/2027 (01/01 nghỉ) có ngày làm việc liền trước là 31/12, ngày làm việc thứ hai trước là 30/12.
 */
class WorkingDayService
{
    private const MAX_SCAN_DAYS = 366;

    public function __construct(protected ServiceCalendarService $calendar) {}

    public function isWorkingDay(Carbon $date): bool
    {
        return $this->calendar->isOpen($date);
    }

    public function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $result = $from->copy();
        $added = 0;
        $scanned = 0;
        while ($added < $days && $scanned++ < self::MAX_SCAN_DAYS) {
            $result->addDay();
            if ($this->isWorkingDay($result)) {
                $added++;
            }
        }

        return $result;
    }

    /** Ngày làm việc thứ $days trước $date (chỉ lấy phần ngày, không tính chính ngày $date). */
    public function subWorkingDays(Carbon $date, int $days): Carbon
    {
        $result = $date->copy()->startOfDay();
        $removed = 0;
        $scanned = 0;
        while ($removed < $days && $scanned++ < self::MAX_SCAN_DAYS) {
            $result->subDay();
            if ($this->isWorkingDay($result)) {
                $removed++;
            }
        }

        return $result;
    }
}

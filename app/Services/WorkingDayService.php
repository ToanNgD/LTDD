<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * Ngày làm việc của công ty: Thứ Hai đến Thứ Bảy, nghỉ Chủ nhật.
 * Ví dụ: gửi 13:00 thứ Sáu + 2 ngày làm việc = 13:00 thứ Hai tuần sau.
 */
class WorkingDayService
{
    public function isWorkingDay(Carbon $date): bool
    {
        return ! $date->isSunday();
    }

    public function addWorkingDays(Carbon $from, int $days): Carbon
    {
        $result = $from->copy();
        $added = 0;
        while ($added < $days) {
            $result->addDay();
            if ($this->isWorkingDay($result)) {
                $added++;
            }
        }

        return $result;
    }

    /** Ngày làm việc thứ $days trước $date (chỉ lấy phần ngày). */
    public function subWorkingDays(Carbon $date, int $days): Carbon
    {
        $result = $date->copy()->startOfDay();
        $removed = 0;
        while ($removed < $days) {
            $result->subDay();
            if ($this->isWorkingDay($result)) {
                $removed++;
            }
        }

        return $result;
    }
}

<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Tên thứ tiếng Việt theo cách viết của báo cáo (thứ Hai … Chủ nhật). */
class VnDate
{
    public const WEEKDAYS = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];

    /** Tên thứ; $midSentence = true thì viết "thứ Năm" để đặt giữa câu. */
    public static function weekday(CarbonInterface $date, bool $midSentence = false): string
    {
        $name = self::WEEKDAYS[$date->isoWeekday()];

        return $midSentence && str_starts_with($name, 'Thứ') ? 'thứ'.mb_substr($name, 3) : $name;
    }

    /** Tên thứ viết tắt: T2 … T7, CN. */
    public static function short(CarbonInterface $date): string
    {
        return $date->isoWeekday() === 7 ? 'CN' : 'T'.($date->isoWeekday() + 1);
    }

    public static function label(CarbonInterface $date, string $format = 'd/m/Y', bool $midSentence = false): string
    {
        return self::weekday($date, $midSentence).' '.$date->format($format);
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MealRegistration;
use App\Support\MealActionLabels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Dữ liệu cho hộp thoại "Chi tiết suất ăn" của nhân viên: thực đơn đã công bố của ngày ăn
 * và diễn biến của chính suất đó (đăng ký, cấp lại QR, check-in, No-show, hủy...).
 */
class MealDetailService
{
    public function __construct(private readonly DashboardService $dashboard) {}

    /**
     * @param  Collection<int, MealRegistration>  $meals
     * @return array<int, array{dishes: ?string, menu_label: string, logs: Collection<int, array{time: ?Carbon, label: string, note: ?string}>}>
     */
    public function forMeals(Collection $meals): array
    {
        $meals = $meals->filter()->unique('id')->values();
        if ($meals->isEmpty()) {
            return [];
        }

        // Chỉ lấy thực đơn của đúng các ngày có suất (danh sách đã phân trang nên số ngày nhỏ).
        $menus = $meals->map(fn (MealRegistration $meal) => $meal->serve_date->toDateString())->unique()
            ->mapWithKeys(function (string $date): array {
                $day = Carbon::parse($date);

                return [$date => $this->dashboard->publishedMenus($day, $day)->first()];
            });
        $logs = AuditLog::query()
            ->whereIn('entity_type', ['meal_registration', 'meal_checkin'])
            ->whereIn('entity_id', $meals->pluck('id'))
            ->orderBy('created_at')->orderBy('id')->get()
            ->groupBy('entity_id');

        return $meals->mapWithKeys(function (MealRegistration $meal) use ($menus, $logs): array {
            $menu = $menus->get($meal->serve_date->toDateString());

            return [$meal->id => [
                'dishes' => $menu['dishes'] ?? null,
                'menu_label' => $menu['label'] ?? 'Chưa có thực đơn',
                'logs' => ($logs->get($meal->id) ?? collect())->map(fn (AuditLog $log): array => [
                    'time' => $log->created_at,
                    'label' => MealActionLabels::label($log->action),
                    'note' => $log->note,
                ])->values(),
            ]];
        })->all();
    }
}

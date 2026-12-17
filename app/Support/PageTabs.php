<?php

namespace App\Support;

use App\Models\User;

/**
 * Các trang cùng một đối tượng nghiệp vụ được gộp thành một mục ở menu bên trái
 * và chuyển qua lại bằng thanh tab ở đầu trang. Đường dẫn, quyền truy cập và
 * xử lý của từng trang giữ nguyên; tab chỉ hiện với người có quyền mở trang đó.
 */
class PageTabs
{
    /**
     * @return list<array{label: string, icon: string, href: string, active: bool}>
     */
    public static function for(string $set, ?User $user): array
    {
        if (! $user || $user->usesInitialPassword()) {
            return [];
        }

        $request = request();
        $screen = $request->route('screen');
        $tab = fn (string $label, string $icon, string $href, bool $active, bool $visible = true) => $visible ? compact('label', 'icon', 'href', 'active') : null;

        $tabs = match ($set) {
            'my-meals' => [
                $tab('Thực đơn & đăng ký', 'bi-journal-richtext', route('employee.screens.show', 'menu'), $request->routeIs('employee.screens.show') && in_array($screen, ['menu', 'registration', 'upcoming'], true)),
                $tab('Nhượng suất & chờ', 'bi-arrow-left-right', route('employee.transfers.index'), $request->routeIs('employee.transfers.*')),
                $tab('Lịch sử suất ăn', 'bi-clock-history', route('employee.meals.history'), $request->routeIs('employee.meals.history')),
            ],
            'kitchen-service' => [
                $tab('Check-in suất ăn', 'bi-upc-scan', route('kitchen.screens.show', 'checkin'), $request->routeIs('kitchen.screens.show') && $screen === 'checkin'),
                $tab('Danh sách suất ăn', 'bi-list-check', route('kitchen.screens.show', 'attendance'), $request->routeIs('kitchen.screens.show') && in_array($screen, ['attendance', 'no-shows'], true)),
            ],
            'account' => [
                $tab('Hồ sơ cá nhân', 'bi-person-circle', route('profile.edit'), $request->routeIs('profile.*')),
                $tab('Đổi mật khẩu', 'bi-key', route('password.change.show'), $request->routeIs('password.change.*')),
                $tab('Nhật ký hoạt động', 'bi-activity', route('account.activity'), $request->routeIs('account.activity')),
                $tab('Hộp thông báo', 'bi-bell', route('notifications.index'), $request->routeIs('notifications.*')),
            ],
            'user-admin' => [
                $tab('Tài khoản', 'bi-people', route('admin.users.index'), $request->routeIs('admin.users.*')),
                $tab('Phòng ban', 'bi-diagram-3', route('admin.departments.index'), $request->routeIs('admin.departments.*'), $user->hasRole('admin')),
                $tab('Phân quyền', 'bi-shield-lock', route('admin.permissions.index'), $request->routeIs('admin.permissions.*'), $user->hasRole('admin')),
            ],
            'service-config' => [
                $tab('Lịch phục vụ', 'bi-calendar3', route('admin.service-calendar.index'), $request->routeIs('admin.service-calendar.*'), $user->hasRole('admin')),
                $tab('Tham số hệ thống', 'bi-sliders', route('admin.settings.index'), $request->routeIs('admin.settings.*'), $user->hasRole('admin')),
            ],
            default => [],
        };

        $tabs = array_values(array_filter($tabs));

        // Chỉ còn một tab thì không cần thanh tab.
        return count($tabs) > 1 ? $tabs : [];
    }
}

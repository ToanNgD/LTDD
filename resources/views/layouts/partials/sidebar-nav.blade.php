{{--
    Menu bên trái theo nhóm chức năng. Mỗi nhóm thu gọn/mở rộng được; nhóm chứa trang đang mở luôn được mở.
    Bếp và Admin có thêm nhóm "Nghiệp vụ nhân viên" (TKH03). Khi thu gọn menu chỉ còn biểu tượng, mọi mục đều hiện.
--}}
@php
    $screen = request()->route('screen');
    $link = fn (string $label, string $icon, string $href, bool $active) => compact('label', 'icon', 'href', 'active');

    $employeeGroup = ['key' => 'employee', 'label' => 'Nghiệp vụ nhân viên', 'open' => false, 'items' => [
        $link('Thực đơn & đăng ký', 'bi-journal-richtext', route('employee.screens.show', 'menu'), request()->routeIs('employee.screens.show') && in_array($screen, ['menu', 'registration'], true)),
        $link('Nhượng suất & chờ', 'bi-arrow-left-right', route('employee.transfers.index'), request()->routeIs('employee.transfers.*')),
        $link('Lịch sử suất ăn', 'bi-clock-history', route('employee.meals.history'), request()->routeIs('employee.meals.history')),
        $link('Phản hồi của tôi', 'bi-chat-left-dots', route('employee.screens.show', 'complaints'), request()->routeIs('employee.screens.show') && $screen === 'complaints'),
    ]];
    $accountItems = [
        $link('Hồ sơ cá nhân', 'bi-person-circle', route('profile.edit'), request()->routeIs('profile.*')),
        $link('Đổi mật khẩu', 'bi-key', route('password.change.show'), request()->routeIs('password.change.*')),
        $link('Nhật ký hoạt động', 'bi-activity', route('account.activity'), request()->routeIs('account.activity')),
        $link('Hộp thông báo', 'bi-bell', route('notifications.index'), request()->routeIs('notifications.*')),
    ];

    $navGroups = match ($sidebarRole) {
        'admin' => array_values(array_filter([
            ['key' => 'home', 'label' => null, 'items' => [
                $link('Tổng quan', 'bi-grid-1x2', route('admin.dashboard'), request()->routeIs('admin.dashboard')),
            ]],
            ['key' => 'ops', 'label' => 'Vận hành', 'open' => true, 'items' => [
                $link('Quản lý tài khoản', 'bi-people', route('admin.users.index'), request()->routeIs('admin.users.*')),
                $link('Duyệt thực đơn', 'bi-calendar2-check', route('admin.menu-approvals'), request()->routeIs('admin.menu-approvals')),
                $link('Báo cáo suất ăn', 'bi-bar-chart', route('admin.reports.index'), request()->routeIs('admin.reports.*')),
                $link('Phản hồi', 'bi-chat-square-text', route('admin.complaints.index'), request()->routeIs('admin.complaints.*')),
            ]],
            $currentUser->hasRole('admin') ? ['key' => 'setup', 'label' => 'Thiết lập hệ thống', 'open' => false, 'items' => [
                $link('Lịch phục vụ', 'bi-calendar3', route('admin.service-calendar.index'), request()->routeIs('admin.service-calendar.*')),
                $link('Tham số hệ thống', 'bi-sliders', route('admin.settings.index'), request()->routeIs('admin.settings.*')),
                $link('Phòng ban', 'bi-diagram-3', route('admin.departments.index'), request()->routeIs('admin.departments.*')),
                $link('Phân quyền', 'bi-shield-lock', route('admin.permissions.index'), request()->routeIs('admin.permissions.*')),
                $link('Thông báo bảng tin', 'bi-megaphone', route('admin.notices.index'), request()->routeIs('admin.notices.*')),
                $link('Nhật ký hệ thống', 'bi-journal-text', route('admin.audit-logs.index'), request()->routeIs('admin.audit-logs.*')),
            ]] : null,
            $employeeGroup,
            ['key' => 'account', 'label' => 'Tài khoản của tôi', 'open' => false, 'items' => $accountItems],
        ])),
        'kitchen' => [
            ['key' => 'home', 'label' => null, 'items' => [
                $link('Tổng quan', 'bi-grid-1x2', route('kitchen.dashboard'), request()->routeIs('kitchen.dashboard')),
            ]],
            ['key' => 'service', 'label' => 'Phục vụ trong ngày', 'open' => true, 'items' => [
                $link('Check-in suất ăn', 'bi-upc-scan', route('kitchen.screens.show', 'checkin'), request()->routeIs('kitchen.screens.show') && $screen === 'checkin'),
                $link('Danh sách suất ăn', 'bi-list-check', route('kitchen.screens.show', 'attendance'), request()->routeIs('kitchen.screens.show') && in_array($screen, ['attendance', 'no-shows'], true)),
            ]],
            ['key' => 'menu', 'label' => 'Thực đơn', 'open' => true, 'items' => [
                $link('Tạo thực đơn', 'bi-journal-plus', route('kitchen.screens.show', 'menu'), request()->routeIs('kitchen.screens.show') && $screen === 'menu'),
                $link('Thực đơn gần đây', 'bi-journals', route('kitchen.screens.show', 'recent-menus'), request()->routeIs('kitchen.screens.show') && $screen === 'recent-menus'),
            ]],
            ['key' => 'feedback', 'label' => 'Phản hồi & báo cáo', 'open' => true, 'items' => [
                $link('Phản hồi nhân viên', 'bi-chat-left-text', route('kitchen.feedbacks.index'), request()->routeIs('kitchen.feedbacks.*')),
                $link('Báo cáo & thống kê', 'bi-bar-chart', route('kitchen.reports.index'), request()->routeIs('kitchen.reports.*')),
            ]],
            $employeeGroup,
            ['key' => 'account', 'label' => 'Tài khoản của tôi', 'open' => false, 'items' => $accountItems],
        ],
        default => [
            ['key' => 'home', 'label' => null, 'items' => [
                $link('Tổng quan', 'bi-grid-1x2', route('employee.dashboard'), request()->routeIs('employee.dashboard')),
            ]],
            ['key' => 'meals', 'label' => 'Suất ăn', 'open' => true, 'items' => [
                $link('Thực đơn & đăng ký', 'bi-journal-richtext', route('employee.screens.show', 'menu'), request()->routeIs('employee.screens.show') && in_array($screen, ['menu', 'registration', 'upcoming'], true)),
                $link('Nhượng suất & chờ', 'bi-arrow-left-right', route('employee.transfers.index'), request()->routeIs('employee.transfers.*') || $screen === 'transfers'),
                $link('Lịch sử suất ăn', 'bi-clock-history', route('employee.meals.history'), request()->routeIs('employee.meals.history')),
            ]],
            ['key' => 'support', 'label' => 'Thông tin & phản hồi', 'open' => true, 'items' => [
                $link('Thông báo bảng tin', 'bi-megaphone', route('employee.screens.show', 'notices'), request()->routeIs('employee.screens.show') && $screen === 'notices'),
                $link('Phản hồi của tôi', 'bi-chat-left-text', route('employee.screens.show', 'complaints'), request()->routeIs('employee.screens.show') && $screen === 'complaints'),
            ]],
            ['key' => 'account', 'label' => 'Tài khoản của tôi', 'open' => false, 'items' => $accountItems],
        ],
    };
@endphp
<nav class="app-sidebar-nav" aria-label="{{ $sidebarTitle }}">
    @foreach ($navGroups as $group)
        @php
            $hasActive = collect($group['items'])->contains(fn ($item) => $item['active']);
            $groupId = 'sidebar-group-'.$sidebarRole.'-'.$group['key'];
            $isOpen = $hasActive || ($group['open'] ?? true);
        @endphp
        @if ($group['label'] === null)
            @foreach ($group['items'] as $item)
                <a class="nav-link {{ $item['active'] ? 'active' : '' }}" href="{{ $item['href'] }}" title="{{ $item['label'] }}" @if ($item['active']) aria-current="page" @endif><i class="bi {{ $item['icon'] }}"></i><span class="app-sidebar-label">{{ $item['label'] }}</span></a>
            @endforeach
        @else
            <div class="app-sidebar-group {{ $isOpen ? 'is-open' : '' }}" data-sidebar-group="{{ $sidebarRole }}-{{ $group['key'] }}" data-has-active="{{ $hasActive ? '1' : '0' }}">
                <button class="app-sidebar-group-toggle" type="button" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" aria-controls="{{ $groupId }}" data-sidebar-group-toggle>
                    <span class="app-sidebar-group-text">{{ $group['label'] }}</span>
                    <span class="app-sidebar-group-count" aria-hidden="true">{{ count($group['items']) }}</span>
                    <i class="bi bi-chevron-down" aria-hidden="true"></i>
                </button>
                <div class="app-sidebar-group-items" id="{{ $groupId }}">
                    @foreach ($group['items'] as $item)
                        <a class="nav-link {{ $item['active'] ? 'active' : '' }}" href="{{ $item['href'] }}" title="{{ $item['label'] }}" @if ($item['active']) aria-current="page" @endif><i class="bi {{ $item['icon'] }}"></i><span class="app-sidebar-label">{{ $item['label'] }}</span></a>
                    @endforeach
                </div>
            </div>
        @endif
    @endforeach
</nav>

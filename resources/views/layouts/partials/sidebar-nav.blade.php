{{--
    Menu bên trái theo nhóm chức năng. Các trang cùng một đối tượng nghiệp vụ được gộp thành một mục,
    chuyển qua lại bằng thanh tab ở đầu trang (App\Support\PageTabs). Mỗi nhóm thu gọn/mở rộng được;
    nhóm chứa trang đang mở luôn được mở. Bếp và Admin có thêm quyền nghiệp vụ Nhân viên (TKH03): nút ở đầu menu
    chuyển qua lại giữa giao diện quản trị/bếp và giao diện nhân viên của chính tài khoản đó.
--}}
@php
    $screen = request()->route('screen');
    $link = fn (string $label, string $icon, string $href, bool $active) => compact('label', 'icon', 'href', 'active');

    // Suất ăn của tôi = Thực đơn & đăng ký + Nhượng suất & chờ + Lịch sử suất ăn.
    $myMealsActive = (request()->routeIs('employee.screens.show') && in_array($screen, ['menu', 'registration', 'upcoming', 'transfers'], true))
        || request()->routeIs('employee.transfers.*', 'employee.meals.history');
    $myMeals = $link('Suất ăn của tôi', 'bi-journal-richtext', route('employee.screens.show', 'menu'), $myMealsActive);
    $myFeedback = $link('Phản hồi của tôi', 'bi-chat-left-dots', route('employee.screens.show', 'complaints'), request()->routeIs('employee.screens.show') && $screen === 'complaints');
    // Tài khoản của tôi = Hồ sơ + Đổi mật khẩu + Nhật ký hoạt động.
    $myAccount = $link('Tài khoản của tôi', 'bi-person-circle', route('profile.edit'), request()->routeIs('profile.*', 'password.change.*', 'account.activity'));
    $myInbox = $link('Hộp thông báo', 'bi-bell', route('notifications.index'), request()->routeIs('notifications.*'));
    $myNotices = $link('Thông báo bảng tin', 'bi-megaphone', route('employee.screens.show', 'notices'), request()->routeIs('employee.screens.show') && $screen === 'notices');
    $modeSwitch = match (true) {
        ($managementRole ?? null) === null => null,
        $sidebarRole === 'employee' => ['label' => $managementRole === 'admin' ? 'Về giao diện quản trị' : 'Về giao diện bếp', 'icon' => $managementRole === 'admin' ? 'bi-shield-lock' : 'bi-fire', 'href' => route($managementRole === 'admin' ? 'admin.dashboard' : 'kitchen.dashboard')],
        default => ['label' => 'Giao diện nhân viên', 'icon' => 'bi-person-badge', 'href' => route('employee.dashboard')],
    };

    $navGroups = match ($sidebarRole) {
        'admin' => array_values(array_filter([
            ['key' => 'home', 'label' => null, 'items' => [
                $link('Tổng quan', 'bi-grid-1x2', route('admin.dashboard'), request()->routeIs('admin.dashboard')),
            ]],
            ['key' => 'ops', 'label' => 'Vận hành', 'open' => true, 'items' => [
                // Tài khoản & quyền = Tài khoản + Phòng ban + Phân quyền (hai tab sau chỉ Admin đầy đủ quyền thấy).
                $link($currentUser->hasRole('admin') ? 'Tài khoản & quyền' : 'Quản lý tài khoản', 'bi-people', route('admin.users.index'), request()->routeIs('admin.users.*', 'admin.departments.*', 'admin.permissions.*')),
                $link('Duyệt thực đơn', 'bi-calendar2-check', route('admin.menu-approvals'), request()->routeIs('admin.menu-approvals')),
                $link('Báo cáo suất ăn', 'bi-bar-chart', route('admin.reports.index'), request()->routeIs('admin.reports.*')),
                $link('Phản hồi', 'bi-chat-square-text', route('admin.complaints.index'), request()->routeIs('admin.complaints.*')),
            ]],
            $currentUser->hasRole('admin') ? ['key' => 'setup', 'label' => 'Thiết lập hệ thống', 'open' => true, 'items' => [
                // Lịch & tham số phục vụ = Lịch phục vụ + Tham số hệ thống.
                $link('Lịch & tham số phục vụ', 'bi-sliders', route('admin.service-calendar.index'), request()->routeIs('admin.service-calendar.*', 'admin.settings.*')),
                $link('Quản lý bảng tin', 'bi-megaphone', route('admin.notices.index'), request()->routeIs('admin.notices.*')),
                $link('Nhật ký hệ thống', 'bi-journal-text', route('admin.audit-logs.index'), request()->routeIs('admin.audit-logs.*')),
            ]] : null,
            ['key' => 'account', 'label' => null, 'items' => [$myAccount, $myInbox]],
        ])),
        'kitchen' => [
            ['key' => 'main', 'label' => null, 'items' => [
                $link('Tổng quan', 'bi-grid-1x2', route('kitchen.dashboard'), request()->routeIs('kitchen.dashboard')),
                // Check-in & danh sách = Check-in suất ăn + Danh sách suất ăn (No-show).
                $link('Check-in & danh sách', 'bi-upc-scan', route('kitchen.screens.show', 'checkin'), request()->routeIs('kitchen.screens.show') && in_array($screen, ['checkin', 'attendance', 'no-shows'], true)),
                // Thực đơn = Tạo thực đơn + Thực đơn gần đây (cùng một trang).
                $link('Thực đơn', 'bi-journal-plus', route('kitchen.screens.show', 'menu'), request()->routeIs('kitchen.screens.show') && in_array($screen, ['menu', 'recent-menus'], true)),
                $link('Phản hồi nhân viên', 'bi-chat-left-text', route('kitchen.feedbacks.index'), request()->routeIs('kitchen.feedbacks.*')),
                $link('Báo cáo & thống kê', 'bi-bar-chart', route('kitchen.reports.index'), request()->routeIs('kitchen.reports.*')),
            ]],
            ['key' => 'account', 'label' => null, 'items' => [$myAccount, $myInbox]],
        ],
        default => [
            ['key' => 'main', 'label' => null, 'items' => [
                $link(($managementRole ?? null) ? 'Tổng quan cá nhân' : 'Tổng quan', 'bi-grid-1x2', route('employee.dashboard'), request()->routeIs('employee.dashboard')),
                $myMeals,
                $myNotices,
                $myInbox,
                $myFeedback,
                $myAccount,
            ]],
        ],
    };
@endphp
<nav class="app-sidebar-nav" aria-label="{{ $sidebarTitle }}">
    @if ($modeSwitch)
        <a class="app-sidebar-mode-switch" href="{{ $modeSwitch['href'] }}" title="{{ $modeSwitch['label'] }}"><i class="bi {{ $modeSwitch['icon'] }}"></i><span class="app-sidebar-label">{{ $modeSwitch['label'] }}</span><i class="bi bi-arrow-left-right ms-auto app-sidebar-label" aria-hidden="true"></i></a>
    @endif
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

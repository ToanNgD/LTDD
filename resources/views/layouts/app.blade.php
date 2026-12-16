<!doctype html>
<html lang="vi">
@php
    $currentUser = auth()->user();
    $headerNotificationService = app(\App\Services\HeaderNotificationService::class);
    $headerNotifications = $currentUser ? $headerNotificationService->latestFor($currentUser, 5) : collect();
    $headerUnreadCount = $currentUser ? $headerNotificationService->unreadCountFor($currentUser) : 0;
    $roleSwitchOriginId = session('local_role_switch_origin_id', session('local_role_switch_admin_id'));
    $localRoleSwitchAvailable = app()->isLocal() && $currentUser !== null;
    $localRoleSwitchUsers = $localRoleSwitchAvailable
        ? \App\Models\User::where('status', \App\Models\User::STATUS_ACTIVE)->whereIn('role', ['admin', 'kitchen', 'kitchen_staff', 'employee', 'student'])->orderBy('role')->orderBy('full_name')->get(['id', 'role', 'full_name', 'email'])
        : collect();
@endphp
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'QLBA CPC1')</title>
    <link rel="icon" href="{{ asset('images/duet-logo.png') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/theme.css') }}" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/portal.css') }}?v={{ filemtime(public_path('css/portal.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/admin.css') }}?v={{ filemtime(public_path('css/admin.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/admin-modules.css') }}?v={{ filemtime(public_path('css/admin-modules.css')) }}" rel="stylesheet">
    <link href="{{ asset('css/responsive.css') }}?v={{ filemtime(public_path('css/responsive.css')) }}" rel="stylesheet">
</head>
<body class="{{ $currentUser ? 'has-role-sidebar' : '' }} {{ $currentUser && ! $currentUser->hasRole('admin', 'kitchen_staff') ? 'employee-interface' : '' }}">
<nav class="navbar navbar-expand-lg navbar-light fixed-top app-navbar">
    <div class="container-fluid px-3 px-lg-4">
        <a class="navbar-brand app-brand fw-bold d-flex align-items-center" href="{{ auth()->check() ? route('dashboard') : route('home') }}">
            <img src="{{ asset('images/duet-logo.png') }}" alt="CPC1" class="me-2">
            <span>Hệ thống quản lý bếp ăn CPC1</span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#appTopbar" aria-controls="appTopbar" aria-expanded="false" aria-label="Mở menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="appTopbar">
            <div class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                @auth
                    @if ($currentUser->hasRole('admin'))
                        <span class="role-chip role-chip--admin"><i class="bi bi-shield-check me-1"></i>Quản trị</span>
                    @elseif ($currentUser->hasRole('kitchen_staff'))
                        <span class="role-chip role-chip--kitchen"><i class="bi bi-fire me-1"></i>Nhân viên bếp</span>
                    @else
                        <span class="role-chip role-chip--employee"><i class="bi bi-person-badge me-1"></i>Nhân viên</span>
                    @endif
                    <span class="navbar-text small text-secondary d-none d-sm-inline">{{ $currentUser->full_name ?: $currentUser->email }}</span>
                    @if ($localRoleSwitchAvailable)
                        <div class="dropdown local-role-switch">
                            <button class="btn btn-outline-secondary btn-sm dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="bi bi-person-gear me-1"></i>Tài khoản</button>
                            <div class="dropdown-menu dropdown-menu-end local-role-switch-menu p-3">
                                @if ($roleSwitchOriginId)
                                    <form method="POST" action="{{ route('local-role-switch.return') }}" class="mb-3">@csrf<button class="btn btn-primary btn-sm w-100"><i class="bi bi-arrow-return-left me-1"></i>Quay lại tài khoản ban đầu</button></form>
                                @endif
                                <form method="POST" action="{{ route('local-role-switch.switch') }}">@csrf
                                    <label class="form-label small fw-semibold" for="local-switch-user">Tài khoản để xem</label>
                                    <select class="form-select form-select-sm mb-2" id="local-switch-user" name="user_id" required>
                                        <option value="">Chọn tài khoản…</option>
                                        @foreach ($localRoleSwitchUsers as $switchUser)
                                            <option value="{{ $switchUser->id }}" @selected($switchUser->id === $currentUser->id)>{{ $switchUser->hasRole('admin') ? 'Admin' : ($switchUser->hasRole('kitchen_staff') ? 'Bếp' : 'Nhân viên') }} · {{ $switchUser->full_name ?: $switchUser->email }}</option>
                                        @endforeach
                                    </select>
                                    <button class="btn btn-outline-primary btn-sm w-100" type="submit">Chuyển tài khoản</button>
                                </form>
                                <small class="d-block text-muted mt-2">Chỉ khả dụng khi ứng dụng chạy môi trường local.</small>
                            </div>
                        </div>
                    @endif
                    @if ($currentUser->hasRole('admin', 'kitchen_staff'))
                        <a class="nav-link header-profile-link {{ request()->routeIs('profile.*') ? 'active fw-semibold text-primary' : '' }}" href="{{ route('profile.edit') }}"><i class="bi bi-person-circle me-1"></i>Hồ sơ</a>
                    @endif
                    <div class="dropdown header-notifications">
                        <button class="nav-link btn btn-link text-decoration-none position-relative {{ request()->routeIs('notifications.*') ? 'active fw-semibold text-primary' : '' }}" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mở bảng thông báo">
                            <i class="bi bi-bell me-1"></i>Thông báo
                            @if ($headerUnreadCount > 0)<span class="header-notification-count">{{ $headerUnreadCount }}</span>@endif
                        </button>
                        <div class="dropdown-menu dropdown-menu-end header-notification-popover p-0">
                            <div class="header-notification-popover-heading"><span class="fw-bold">Thông báo</span><span class="small text-muted">{{ $headerUnreadCount }} chưa đọc</span></div>
                            <div class="header-notification-list">
                                @forelse ($headerNotifications as $notification)
                                    <form method="POST" action="{{ route('notifications.open') }}" class="header-notification-item-form">
                                        @csrf
                                        <input type="hidden" name="notification_id" value="{{ $notification['id'] }}">
                                        <button type="submit" class="header-notification-item {{ $notification['is_read'] ? '' : 'is-unread' }}">
                                            <span class="header-notification-item-icon"><i class="bi {{ $notification['icon'] }}"></i></span>
                                            <span class="header-notification-item-copy">
                                                <strong>{{ $notification['title'] }}</strong>
                                                <span>{{ $notification['message'] }}</span>
                                                <time>{{ $notification['created_at']?->diffForHumans() }}</time>
                                            </span>
                                            @unless ($notification['is_read']) <span class="header-notification-unread-dot" aria-label="Chưa đọc"></span> @endunless
                                        </button>
                                    </form>
                                @empty
                                    <div class="header-notification-empty"><i class="bi bi-bell-slash me-1"></i>Chưa có thông báo.</div>
                                @endforelse
                            </div>
                            <a class="header-notification-details" href="{{ route('notifications.index') }}">Xem chi tiết thông báo<i class="bi bi-arrow-right ms-2"></i></a>
                        </div>
                    </div>
                    <form method="post" action="{{ route('logout') }}" class="ms-lg-1">
                        @csrf
                        <button class="btn btn-outline-primary btn-sm">Đăng xuất</button>
                    </form>
                @else
                    <a class="nav-link" href="{{ route('home') }}">Trang chủ</a>
                    <a class="btn btn-primary btn-sm ms-lg-2" href="{{ route('login') }}">Đăng nhập</a>
                @endauth
            </div>
        </div>
    </div>
</nav>

@php
    $hasSidebar = (bool) $currentUser;
    $sidebarRole = $currentUser?->hasRole('admin')
        ? 'admin'
        : ($currentUser?->hasRole('kitchen_staff') ? 'kitchen' : 'employee');
    $sidebarTitle = match ($sidebarRole) {
        'admin' => 'Menu quản trị',
        'kitchen' => 'Vận hành bếp',
        default => 'Cổng nhân viên',
    };
    $sidebarSubtitle = match ($sidebarRole) {
        'admin' => 'Quản lý hệ thống CPC1',
        'kitchen' => 'Check-in & thực đơn',
        default => 'Suất ăn & phản hồi',
    };
    $sidebarMark = match ($sidebarRole) {
        'admin' => 'bi-shield-lock',
        'kitchen' => 'bi-fire',
        default => 'bi-cup-hot',
    };
@endphp
<div class="app-shell {{ $hasSidebar ? 'app-shell--sidebar' : '' }}">
    @if ($hasSidebar)
        <aside class="app-sidebar collapse d-lg-flex flex-column app-sidebar--{{ $sidebarRole }} {{ $sidebarRole === 'admin' ? 'app-sidebar--admin' : '' }}" id="roleSidebar">
            <div class="app-sidebar-title">
                <i class="bi {{ $sidebarMark }} app-sidebar-mark"></i>
                <div class="app-sidebar-title-copy">
                    <strong>{{ $sidebarTitle }}</strong>
                    <span>{{ $sidebarSubtitle }}</span>
                </div>
                <button
                    class="app-sidebar-toggle d-none d-lg-flex"
                    type="button"
                    data-sidebar-toggle
                    aria-label="Thu gọn menu"
                    title="Thu gọn menu"
                    aria-expanded="true"
                    aria-controls="roleSidebar"
                >
                    <i class="bi bi-chevron-bar-left"></i>
                </button>
            </div>
            <nav class="nav flex-column">
                @if ($sidebarRole === 'admin')
                    <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" title="Tổng quan"><i class="bi bi-grid-1x2"></i><span class="app-sidebar-label">Tổng quan</span></a>
                    <span class="app-sidebar-group-label">Vận hành</span>
                    <a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}" title="Quản lý tài khoản"><i class="bi bi-people"></i><span class="app-sidebar-label">Quản lý tài khoản</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.menu-approvals') ? 'active' : '' }}" href="{{ route('admin.menu-approvals') }}" title="Duyệt thực đơn"><i class="bi bi-calendar2-check"></i><span class="app-sidebar-label">Duyệt thực đơn</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.meals.override.form') ? 'active' : '' }}" href="{{ route('admin.meals.override.form') }}" title="Điều chỉnh suất ăn"><i class="bi bi-sliders"></i><span class="app-sidebar-label">Điều chỉnh suất ăn</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}" title="Báo cáo suất ăn"><i class="bi bi-bar-chart"></i><span class="app-sidebar-label">Báo cáo suất ăn</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.complaints.*') ? 'active' : '' }}" href="{{ route('admin.complaints.index') }}" title="Khiếu nại"><i class="bi bi-chat-square-text"></i><span class="app-sidebar-label">Khiếu nại</span></a>
                    <span class="app-sidebar-group-label">Thiết lập</span>
                    <a class="nav-link {{ request()->routeIs('admin.notices.*') ? 'active' : '' }}" href="{{ route('admin.notices.index') }}" title="Thông báo"><i class="bi bi-megaphone"></i><span class="app-sidebar-label">Thông báo</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.permissions.*') ? 'active' : '' }}" href="{{ route('admin.permissions.index') }}" title="Phân quyền"><i class="bi bi-shield-lock"></i><span class="app-sidebar-label">Phân quyền</span></a>
                @elseif ($sidebarRole === 'kitchen')
                    <a class="nav-link {{ request()->routeIs('kitchen.dashboard') ? 'active' : '' }}" href="{{ route('kitchen.dashboard') }}" title="Tổng quan"><i class="bi bi-grid-1x2"></i><span class="app-sidebar-label">Tổng quan</span></a>
                    <span class="app-sidebar-group-label">Phục vụ trong ngày</span>
                    <a class="nav-link {{ request()->route('screen') === 'checkin' ? 'active' : '' }}" href="{{ route('kitchen.screens.show', 'checkin') }}" title="Check-in suất ăn"><i class="bi bi-upc-scan"></i><span class="app-sidebar-label">Check-in suất ăn</span></a>
                    <a class="nav-link {{ request()->route('screen') === 'attendance' ? 'active' : '' }}" href="{{ route('kitchen.screens.show', 'attendance') }}" title="Danh sách suất ăn"><i class="bi bi-list-check"></i><span class="app-sidebar-label">Danh sách suất ăn</span></a>
                    <span class="app-sidebar-group-label">Thực đơn</span>
                    <a class="nav-link {{ request()->route('screen') === 'menu' ? 'active' : '' }}" href="{{ route('kitchen.screens.show', 'menu') }}" title="Quản lý thực đơn"><i class="bi bi-journal-plus"></i><span class="app-sidebar-label">Tạo thực đơn</span></a>
                    <a class="nav-link {{ request()->route('screen') === 'recent-menus' ? 'active' : '' }}" href="{{ route('kitchen.screens.show', 'recent-menus') }}" title="Thực đơn gần đây"><i class="bi bi-journals"></i><span class="app-sidebar-label">Thực đơn gần đây</span></a>
                    <a class="nav-link {{ request()->routeIs('kitchen.feedbacks.*') ? 'active' : '' }}" href="{{ route('kitchen.feedbacks.index') }}" title="Phản hồi nhân viên"><i class="bi bi-chat-left-text"></i><span class="app-sidebar-label">Phản hồi nhân viên</span></a>
                    <span class="app-sidebar-group-label">Cá nhân</span>
                    <a class="nav-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}" href="{{ route('notifications.index') }}" title="Thông báo"><i class="bi bi-bell"></i><span class="app-sidebar-label">Thông báo</span></a>
                    <a class="nav-link {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.edit') }}" title="Hồ sơ"><i class="bi bi-person-circle"></i><span class="app-sidebar-label">Hồ sơ</span></a>
                @else
                    <a class="nav-link {{ request()->routeIs('employee.dashboard') ? 'active' : '' }}" href="{{ route('employee.dashboard') }}" title="Tổng quan"><i class="bi bi-grid-1x2"></i><span class="app-sidebar-label">Tổng quan</span></a>
                    <a class="nav-link {{ request()->routeIs('profile.*') ? 'active' : '' }}" href="{{ route('profile.edit') }}" title="Hồ sơ của tôi"><i class="bi bi-person-vcard"></i><span class="app-sidebar-label">Hồ sơ của tôi</span></a>
                    <span class="app-sidebar-group-label">Suất ăn</span>
                    <a class="nav-link {{ request()->route('screen') === 'menu' ? 'active' : '' }}" href="{{ route('employee.screens.show', 'menu') }}" title="Thực đơn"><i class="bi bi-journal-richtext"></i><span class="app-sidebar-label">Thực đơn</span></a>
                    <a class="nav-link {{ request()->route('screen') === 'registration' ? 'active' : '' }}" href="{{ route('employee.screens.show', 'registration') }}" title="Đăng ký suất ăn"><i class="bi bi-calendar-plus"></i><span class="app-sidebar-label">Đăng ký suất ăn</span></a>
                    <a class="nav-link {{ request()->routeIs('employee.transfers.*') || request()->routeIs('employee.waitlist.*') || request()->route('screen') === 'transfers' ? 'active' : '' }}" href="{{ route('employee.transfers.index') }}" title="Nhượng suất ăn"><i class="bi bi-arrow-left-right"></i><span class="app-sidebar-label">Nhượng suất & chờ</span></a>
                    <a class="nav-link {{ request()->routeIs('employee.meals.history') ? 'active' : '' }}" href="{{ route('employee.meals.history') }}" title="Nhật ký suất ăn"><i class="bi bi-clock-history"></i><span class="app-sidebar-label">Nhật ký suất ăn</span></a>
                    <span class="app-sidebar-group-label">Thông tin & hỗ trợ</span>
                    <a class="nav-link {{ request()->route('screen') === 'notices' ? 'active' : '' }}" href="{{ route('employee.screens.show', 'notices') }}" title="Thông báo"><i class="bi bi-megaphone"></i><span class="app-sidebar-label">Thông báo bảng tin</span></a>
                    <a class="nav-link {{ request()->routeIs('notifications.*') ? 'active' : '' }}" href="{{ route('notifications.index') }}" title="Hộp thông báo"><i class="bi bi-bell"></i><span class="app-sidebar-label">Hộp thông báo</span></a>
                    <a class="nav-link employee-sidebar-complaints {{ request()->route('screen') === 'complaints' ? 'active' : '' }}" href="{{ route('employee.screens.show', 'complaints') }}" title="Góp ý / khiếu nại"><i class="bi bi-chat-left-text"></i><span class="app-sidebar-label">Góp ý / khiếu nại</span></a>
                @endif
            </nav>
        </aside>
    @endif

    <main class="app-main">
        @if ($hasSidebar)
            <button class="btn btn-outline-primary btn-sm d-lg-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#roleSidebar" aria-controls="roleSidebar" aria-expanded="false">
                <i class="bi bi-list me-1"></i>{{ $sidebarTitle }}
            </button>
        @endif
        @yield('content')
    </main>
</div>
<footer class="app-footer">QLBA CPC1 · Hệ thống quản lý bếp ăn</footer>
@include('layouts.toasts')
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="{{ asset('js/toasts.js') }}?v={{ filemtime(public_path('js/toasts.js')) }}" defer></script>
<script src="{{ asset('js/app.js') }}?v={{ filemtime(public_path('js/app.js')) }}" defer></script>
@stack('scripts')
</body>
</html>

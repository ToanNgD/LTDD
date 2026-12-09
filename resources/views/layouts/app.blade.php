<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'QLBA CPC1')</title>
    <link rel="icon" href="{{ asset('images/duet-logo.png') }}">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/pharma-theme.css') }}" rel="stylesheet">
    <link href="{{ asset('css/qlba-laravel.css') }}" rel="stylesheet">
    <link href="{{ asset('css/qlba-dashboard.css') }}" rel="stylesheet">
    <link href="{{ asset('css/qlba-admin.css') }}" rel="stylesheet">
    <link href="{{ asset('css/qlba-admin-modules.css') }}" rel="stylesheet">
    <link href="{{ asset('css/qlba-responsive.css') }}" rel="stylesheet">
</head>
<body>
@php
    $currentUser = auth()->user();
@endphp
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
                    @if (auth()->user()->hasRole('admin'))
                        <span class="admin-role-chip"><i class="bi bi-shield-check me-1"></i>Quản trị</span>
                    @endif
                    <span class="navbar-text small text-secondary">{{ auth()->user()->name ?: auth()->user()->email }}</span>
                    <a class="nav-link" href="{{ route('profile.edit') }}"><i class="bi bi-person-circle me-1"></i>Hồ sơ</a>
                    <a class="nav-link" href="{{ route('menu-notifications.index') }}"><i class="bi bi-bell me-1"></i>Thông báo</a>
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
    $hasSidebar = $currentUser && ($currentUser->hasRole('admin') || $currentUser->hasRole('kitchen_staff'));
@endphp
<div class="app-shell {{ $hasSidebar ? 'app-shell--sidebar' : '' }}">
    @if ($hasSidebar)
        @php($isAdmin = $currentUser->hasRole('admin'))
        <aside class="app-sidebar collapse d-lg-flex flex-column {{ $isAdmin ? 'app-sidebar--admin' : 'app-sidebar--kitchen' }}" id="roleSidebar">
            <div class="app-sidebar-title">
                @if ($isAdmin)
                    <i class="bi bi-shield-lock app-sidebar-mark"></i>
                @endif
                <div class="app-sidebar-title-copy">
                    <strong>{{ $isAdmin ? 'Menu quản trị' : 'Menu chức năng' }}</strong>
                    <span>{{ $isAdmin ? 'Quản lý hệ thống CPC1' : 'Vận hành bếp ăn' }}</span>
                </div>
                @if ($isAdmin)
                    <button class="admin-sidebar-toggle d-none d-lg-flex" type="button" data-admin-sidebar-toggle aria-label="Thu gọn menu" title="Thu gọn menu" aria-expanded="true">
                        <i class="bi bi-chevron-bar-left"></i>
                    </button>
                @endif
            </div>
            <nav class="nav flex-column">
                @if ($isAdmin)
                    <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}" title="Tổng quan"><i class="bi bi-grid-1x2"></i><span class="app-sidebar-label">Tổng quan</span></a>
                    <span class="app-sidebar-group-label">Vận hành</span>
                    <a class="nav-link {{ request()->routeIs('admin.users.*') ? 'active' : '' }}" href="{{ route('admin.users.index') }}" title="Quản lý tài khoản"><i class="bi bi-people"></i><span class="app-sidebar-label">Quản lý tài khoản</span></a>
                    <a class="nav-link" href="{{ route('admin.dashboard') }}#admin-menu-approvals" title="Duyệt thực đơn"><i class="bi bi-calendar2-check"></i><span class="app-sidebar-label">Duyệt thực đơn</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}" href="{{ route('admin.reports.index') }}" title="Báo cáo suất ăn"><i class="bi bi-bar-chart"></i><span class="app-sidebar-label">Báo cáo suất ăn</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.complaints.*') ? 'active' : '' }}" href="{{ route('admin.complaints.index') }}" title="Khiếu nại"><i class="bi bi-chat-square-text"></i><span class="app-sidebar-label">Khiếu nại</span></a>
                    <span class="app-sidebar-group-label">Thiết lập</span>
                    <a class="nav-link {{ request()->routeIs('admin.notices.*') ? 'active' : '' }}" href="{{ route('admin.notices.index') }}" title="Thông báo"><i class="bi bi-megaphone"></i><span class="app-sidebar-label">Thông báo</span></a>
                    <a class="nav-link {{ request()->routeIs('admin.permissions.*') ? 'active' : '' }}" href="{{ route('admin.permissions.index') }}" title="Phân quyền"><i class="bi bi-shield-lock"></i><span class="app-sidebar-label">Phân quyền</span></a>
                @else
                    <a class="nav-link {{ request()->routeIs('kitchen.dashboard') ? 'active' : '' }}" href="{{ route('kitchen.dashboard') }}" title="Tổng quan"><i class="bi bi-grid-1x2"></i><span class="app-sidebar-label">Tổng quan</span></a>
                    <a class="nav-link" href="{{ route('kitchen.dashboard') }}#manual-checkin" title="Check-in suất ăn"><i class="bi bi-check2-circle"></i><span class="app-sidebar-label">Check-in suất ăn</span></a>
                    <a class="nav-link" href="{{ route('kitchen.dashboard') }}#today-attendance" title="Danh sách suất ăn"><i class="bi bi-list-check"></i><span class="app-sidebar-label">Danh sách suất ăn</span></a>
                    <a class="nav-link" href="{{ route('kitchen.dashboard') }}#kitchen-menu" title="Quản lý thực đơn"><i class="bi bi-journal-plus"></i><span class="app-sidebar-label">Quản lý thực đơn</span></a>
                    <a class="nav-link" href="{{ route('kitchen.dashboard') }}#kitchen-noshow" title="Đánh dấu không đến"><i class="bi bi-person-x"></i><span class="app-sidebar-label">Đánh dấu không đến</span></a>
                    <a class="nav-link {{ request()->routeIs('kitchen.menu-templates.*') ? 'active' : '' }}" href="{{ route('kitchen.menu-templates.index') }}" title="Mẫu thực đơn"><i class="bi bi-calendar2-week"></i><span class="app-sidebar-label">Mẫu thực đơn</span></a>
                @endif
            </nav>
        </aside>
    @endif

    <main class="app-main">
        @if ($hasSidebar)
            <button class="btn btn-outline-primary btn-sm d-lg-none mb-3" type="button" data-bs-toggle="collapse" data-bs-target="#roleSidebar" aria-controls="roleSidebar" aria-expanded="false">
                <i class="bi bi-list me-1"></i>{{ $currentUser->hasRole('admin') ? 'Menu quản trị' : 'Menu chức năng' }}
            </button>
        @endif
        @if (session('success'))
            <div class="alert alert-success shadow-sm">{{ session('success') }}</div>
        @endif
        @if ($errors->any())
            <div class="alert alert-danger shadow-sm">
                <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        @yield('content')
    </main>
</div>
<footer class="app-footer">QLBA CPC1 · Hệ thống quản lý bếp ăn</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@if ($currentUser?->hasRole('admin'))
    <script>
        (() => {
            const toggle = document.querySelector('[data-admin-sidebar-toggle]');
            if (!toggle) return;

            const storageKey = 'qlba-admin-sidebar-collapsed';
            const setCollapsed = (collapsed) => {
                document.body.classList.toggle('admin-sidebar-collapsed', collapsed);
                toggle.setAttribute('aria-expanded', String(!collapsed));
                toggle.setAttribute('aria-label', collapsed ? 'Mở rộng menu' : 'Thu gọn menu');
                toggle.title = collapsed ? 'Mở rộng menu' : 'Thu gọn menu';
                toggle.querySelector('i').className = collapsed
                    ? 'bi bi-chevron-bar-right'
                    : 'bi bi-chevron-bar-left';
            };

            setCollapsed(window.localStorage.getItem(storageKey) === 'true');
            toggle.addEventListener('click', () => {
                const collapsed = !document.body.classList.contains('admin-sidebar-collapsed');
                setCollapsed(collapsed);
                window.localStorage.setItem(storageKey, String(collapsed));
            });
        })();
    </script>
@endif
</body>
</html>

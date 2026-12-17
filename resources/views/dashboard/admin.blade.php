@extends('layouts.app')

@section('title', 'Quản trị | QLBA CPC1')

@section('content')
    @php
        $menuStatusLabels = \App\Models\Menu::STATUS_LABELS;
        $menuStatusClasses = \App\Models\Menu::STATUS_CLASSES;
        $isOverview = true;
    @endphp

    <div class="admin-page admin-dashboard" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-shield-check me-1"></i>Trung tâm quản trị</span>
                <h1 class="admin-page-title">{{ $isOverview ? 'Bảng điều khiển' : 'Duyệt thực đơn' }}</h1>
                <p class="admin-page-subtitle">
                    {{ $isOverview ? 'Báo cáo tóm tắt nhân sự, suất ăn và các công việc cần xử lý.' : 'Kiểm tra nội dung bếp gửi và phản hồi.' }}
                </p>
            </div>
            <div class="admin-header-date">
                <i class="bi bi-calendar3"></i>
                <span>{{ now()->translatedFormat('l, d/m/Y') }}</span>
            </div>
        </header>

        @if ($isOverview)
            <div class="admin-kpi-grid mb-4">
                @foreach ([
                    ['label' => 'Tài khoản hoạt động', 'value' => $employeeCount, 'icon' => 'bi-people-fill', 'color' => 'blue'],
                    ['label' => 'Tài khoản chờ phân quyền', 'value' => $pendingUsers, 'icon' => 'bi-person-check-fill', 'color' => 'amber'],
                    ['label' => 'Suất ăn ngày mai', 'value' => $tomorrowMeals, 'icon' => 'bi-egg-fried', 'color' => 'green'],
                        ['label' => 'Thực đơn chờ duyệt', 'value' => $pendingMenus, 'icon' => 'bi-calendar2-check', 'color' => 'violet'],
                    ['label' => 'Phản hồi chưa xử lý', 'value' => $pendingComplaints, 'icon' => 'bi-chat-square-dots-fill', 'color' => 'red'],
                    ['label' => 'Phản hồi quá hạn', 'value' => $overdueComplaints, 'icon' => 'bi-alarm', 'color' => 'red'],
                    ['label' => 'Đề xuất điều chỉnh chờ duyệt', 'value' => $pendingChangeRequests, 'icon' => 'bi-pencil-square', 'color' => 'violet'],
                ] as $stat)
                    <article class="admin-kpi-card admin-kpi-{{ $stat['color'] }}">
                        <span class="admin-kpi-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                        <span class="admin-kpi-copy">
                            <span class="admin-kpi-label">{{ $stat['label'] }}</span>
                            <span class="admin-kpi-value">{{ number_format($stat['value']) }}</span>
                        </span>
                    </article>
                @endforeach
            </div>

            @include('reports.partials.day-stats', ['stats' => $todayStats, 'title' => 'Suất ăn hôm nay'])

            <section class="card admin-panel-card">
                <div class="card-header admin-panel-heading">
                    <div>
                        <span class="admin-panel-icon"><i class="bi bi-calendar2-check"></i></span>
                        <span><strong>Tóm tắt thực đơn gần đây</strong><small>Trạng thái thực đơn do bộ phận bếp gửi</small></span>
                    </div>
                    <span class="badge rounded-pill text-bg-primary">{{ $pendingMenus }} chờ duyệt</span>
                </div>
                <div class="list-filter-bar">
                    <div class="flex-grow-1">
                        <label class="form-label" for="pending_menu_search">Tìm thực đơn</label>
                        <input class="form-control" id="pending_menu_search" type="search" maxlength="100" placeholder="Món ăn hoặc người gửi" data-filter-control="search">
                    </div>
                    <div>
                        <label class="form-label" for="pending_menu_date">Ngày thực đơn</label>
                        <input class="form-control" id="pending_menu_date" type="date" data-filter-control="date">
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>Ngày</th><th>Thực đơn</th><th>Trạng thái</th></tr></thead>
                        <tbody>
                            @forelse ($recentMenus as $menu)
                                <tr data-filter-item data-filter-date="{{ $menu->serve_date->toDateString() }}">
                                    <td class="text-nowrap fw-semibold">{{ $menu->serve_date->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="admin-menu-preview">
                                            <span><strong>Ca trưa:</strong> {{ $menu->dishes ?: 'Chưa cập nhật' }}</span>
                                        </div>
                                    </td>
                                    <td><span class="badge {{ $menuStatusClasses[$menu->status] ?? 'text-bg-secondary' }}">{{ $menuStatusLabels[$menu->status] ?? $menu->status }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="admin-empty-cell"><i class="bi bi-calendar2-x"></i><span>Chưa có thực đơn gần đây.</span></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection

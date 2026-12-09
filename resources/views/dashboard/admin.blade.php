@extends('layouts.app')

@section('title', 'Quản trị | QLBA CPC1')

@section('content')
    @php
        $menuStatusLabels = [
            'draft' => 'Bản nháp',
            'pending_approval' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Cần chỉnh sửa',
        ];
        $menuStatusClasses = [
            'draft' => 'text-bg-secondary',
            'pending_approval' => 'text-bg-warning',
            'approved' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
        ];
    @endphp

    <div class="admin-page admin-dashboard">
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-shield-check me-1"></i>Trung tâm quản trị</span>
                <h1 class="admin-page-title">Bảng điều khiển</h1>
                <p class="admin-page-subtitle">Tổng quan nhân sự, suất ăn và các công việc cần xử lý.</p>
            </div>
            <div class="admin-header-date">
                <i class="bi bi-calendar3"></i>
                <span>{{ now()->translatedFormat('l, d/m/Y') }}</span>
            </div>
        </header>

        <div class="admin-kpi-grid mb-4">
            @foreach ([
                ['label' => 'Nhân viên hoạt động', 'value' => $employeeCount, 'icon' => 'bi-people-fill', 'color' => 'blue', 'href' => route('admin.users.index')],
                ['label' => 'Tài khoản chờ duyệt', 'value' => $pendingUsers, 'icon' => 'bi-person-check-fill', 'color' => 'amber', 'href' => route('admin.users.index')],
                ['label' => 'Suất ăn ngày mai', 'value' => $tomorrowMeals, 'icon' => 'bi-egg-fried', 'color' => 'green', 'href' => route('admin.reports.index')],
                ['label' => 'Thực đơn chờ duyệt', 'value' => $pendingMenus, 'icon' => 'bi-calendar2-check', 'color' => 'violet', 'href' => '#admin-menu-approvals'],
                ['label' => 'Khiếu nại cần xử lý', 'value' => $pendingComplaints, 'icon' => 'bi-chat-square-dots-fill', 'color' => 'red', 'href' => route('admin.complaints.index')],
            ] as $stat)
                <a class="admin-kpi-card admin-kpi-{{ $stat['color'] }}" href="{{ $stat['href'] }}">
                    <span class="admin-kpi-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                    <span class="admin-kpi-copy">
                        <span class="admin-kpi-label">{{ $stat['label'] }}</span>
                        <span class="admin-kpi-value">{{ number_format($stat['value']) }}</span>
                    </span>
                    <i class="bi bi-arrow-up-right admin-kpi-arrow"></i>
                </a>
            @endforeach
        </div>

        <section class="admin-quick-links mb-4" aria-label="Lối tắt quản trị">
            <a class="admin-quick-link" href="{{ route('admin.users.index') }}"><span><i class="bi bi-person-plus"></i></span><strong>Tài khoản</strong><small>Quản lý nhân viên</small></a>
            <a class="admin-quick-link" href="{{ route('admin.reports.index') }}"><span><i class="bi bi-bar-chart-line"></i></span><strong>Báo cáo suất ăn</strong><small>Xem và xuất báo cáo</small></a>
            <a class="admin-quick-link" href="{{ route('admin.complaints.index') }}"><span><i class="bi bi-chat-left-text"></i></span><strong>Khiếu nại</strong><small>Phản hồi nhân viên</small></a>
            <a class="admin-quick-link" href="{{ route('admin.notices.index') }}"><span><i class="bi bi-megaphone"></i></span><strong>Thông báo</strong><small>Quản lý nội dung</small></a>
            <a class="admin-quick-link" href="{{ route('admin.permissions.index') }}"><span><i class="bi bi-shield-lock"></i></span><strong>Phân quyền</strong><small>Cấu hình theo vai trò</small></a>
        </section>

        <div class="row g-4 align-items-start">
            <section class="col-xl-8" id="admin-menu-approvals">
                <div class="card admin-panel-card">
                    <div class="card-header admin-panel-heading">
                        <div>
                            <span class="admin-panel-icon"><i class="bi bi-calendar2-check"></i></span>
                            <span><strong>Duyệt thực đơn</strong><small>Kiểm tra nội dung bếp gửi và phản hồi</small></span>
                        </div>
                        <span class="badge rounded-pill text-bg-primary">{{ $pendingMenus }} chờ duyệt</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table admin-table align-middle mb-0">
                            <thead><tr><th>Ngày</th><th>Thực đơn</th><th>Trạng thái</th><th class="admin-approval-column">Xử lý</th></tr></thead>
                            <tbody>
                                @forelse ($recentMenus as $menu)
                                    <tr>
                                        <td class="text-nowrap fw-semibold">{{ $menu->menu_date->format('d/m/Y') }}</td>
                                        <td>
                                            <div class="admin-menu-preview">
                                                <span><strong>Sáng:</strong> {{ $menu->breakfast ?: 'Chưa cập nhật' }}</span>
                                                <span><strong>Trưa:</strong> {{ $menu->lunch ?: 'Chưa cập nhật' }}</span>
                                                <span><strong>Tối:</strong> {{ $menu->dinner ?: 'Chưa cập nhật' }}</span>
                                            </div>
                                        </td>
                                        <td><span class="badge {{ $menuStatusClasses[$menu->approval_status] ?? 'text-bg-secondary' }}">{{ $menuStatusLabels[$menu->approval_status] ?? $menu->approval_status }}</span></td>
                                        <td>
                                            @if (in_array($menu->approval_status, ['pending_approval', 'rejected']))
                                                @php
                                                    $approvalExpired = $menu->is_expired || ($menu->approval_deadline && $menu->approval_deadline->isPast());
                                                @endphp
                                                <form method="POST" action="{{ route('admin.menus.approve', $menu->menu_date->toDateString()) }}" class="admin-inline-action mb-2">
                                                    @csrf
                                                    <input class="form-control form-control-sm" name="comments" value="{{ old('comments') }}" placeholder="{{ $approvalExpired ? 'Ghi chú bắt buộc vì đã hết hạn' : 'Ghi chú duyệt (không bắt buộc)' }}">
                                                    <button class="btn btn-success btn-sm text-nowrap" type="submit"><i class="bi bi-check2 me-1"></i>{{ $approvalExpired ? 'Lưu ghi chú' : 'Duyệt' }}</button>
                                                </form>
                                                <form method="POST" action="{{ route('admin.menus.reject', $menu->menu_date->toDateString()) }}" class="admin-inline-action">
                                                    @csrf
                                                    <input class="form-control form-control-sm" name="rejection_reason" value="{{ old('rejection_reason') }}" placeholder="Lý do từ chối" required>
                                                    <button class="btn btn-outline-danger btn-sm text-nowrap" type="submit"><i class="bi bi-x-lg me-1"></i>Từ chối</button>
                                                </form>
                                            @else
                                                <span class="small text-muted">Không cần xử lý</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="admin-empty-cell"><i class="bi bi-calendar2-x"></i><span>Chưa có thực đơn gần đây.</span></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <aside class="col-xl-4">
                <section class="card admin-panel-card">
                    <div class="card-header admin-panel-heading">
                        <div><span class="admin-panel-icon admin-panel-icon-amber"><i class="bi bi-sliders"></i></span><span><strong>Điều chỉnh suất ăn</strong><small>Hỗ trợ bật / tắt suất ngoài hạn</small></span></div>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('admin.meals.override') }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label for="override_student_id" class="form-label">Mã nhân viên</label>
                                <input id="override_student_id" class="form-control" name="student_id" value="{{ old('student_id') }}" required>
                            </div>
                            <div class="col-12">
                                <label for="override_date" class="form-label">Ngày áp dụng <span class="text-muted fw-normal">(mặc định ngày mai)</span></label>
                                <input id="override_date" class="form-control" type="date" name="date" value="{{ old('date') }}">
                            </div>
                            <div class="col-12">
                                <label for="override_action" class="form-label">Thao tác</label>
                                <select id="override_action" class="form-select" name="action" required>
                                    <option value="on" @selected(old('action', 'on') === 'on')>Bật suất</option>
                                    <option value="off" @selected(old('action') === 'off')>Tắt suất</option>
                                </select>
                            </div>
                            <div class="col-12"><button class="btn btn-outline-primary w-100" type="submit"><i class="bi bi-arrow-repeat me-1"></i>Áp dụng điều chỉnh</button></div>
                        </form>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

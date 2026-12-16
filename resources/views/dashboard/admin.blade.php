@extends('layouts.app')

@section('title', 'Quản trị | QLBA CPC1')

@section('content')
    @php
        $menuStatusLabels = [
            'draft' => 'Bản nháp',
            'pending' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Cần chỉnh sửa',
            'expired' => 'Hết hạn duyệt',
        ];
        $menuStatusClasses = [
            'draft' => 'text-bg-secondary',
            'pending' => 'text-bg-warning',
            'approved' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
            'expired' => 'text-bg-dark',
        ];
        $isOverview = $screen === 'overview';
        $isMenuApprovalScreen = $screen === 'menu-approvals';
    @endphp

    <div class="admin-page admin-dashboard" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-shield-check me-1"></i>Trung tâm quản trị</span>
                <h1 class="admin-page-title">{{ $isOverview ? 'Bảng điều khiển' : ($isMenuApprovalScreen ? 'Duyệt thực đơn' : 'Điều chỉnh suất ăn') }}</h1>
                <p class="admin-page-subtitle">
                    {{ $isOverview ? 'Báo cáo tóm tắt nhân sự, suất ăn và các công việc cần xử lý.' : ($isMenuApprovalScreen ? 'Kiểm tra nội dung bếp gửi và phản hồi.' : 'Điều chỉnh suất ăn ngoài thời hạn đăng ký.') }}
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
                    ['label' => 'Nhân viên hoạt động', 'value' => $employeeCount, 'icon' => 'bi-people-fill', 'color' => 'blue'],
                    ['label' => 'Tài khoản chờ duyệt', 'value' => $pendingUsers, 'icon' => 'bi-person-check-fill', 'color' => 'amber'],
                    ['label' => 'Suất ăn ngày mai', 'value' => $tomorrowMeals, 'icon' => 'bi-egg-fried', 'color' => 'green'],
                        ['label' => 'Thực đơn chờ duyệt', 'value' => $pendingMenus, 'icon' => 'bi-calendar2-check', 'color' => 'violet'],
                    ['label' => 'Khiếu nại cần xử lý', 'value' => $pendingComplaints, 'icon' => 'bi-chat-square-dots-fill', 'color' => 'red'],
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
        @elseif ($isMenuApprovalScreen)
            <section class="card admin-panel-card">
                <div class="card-header admin-panel-heading">
                    <div>
                        <span class="admin-panel-icon"><i class="bi bi-calendar2-check"></i></span>
                        <span><strong>Thực đơn chờ xử lý</strong><small>Chọn thao tác để mở biểu mẫu phản hồi</small></span>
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
                        <thead><tr><th>Ngày</th><th>Thực đơn</th><th>Người gửi</th><th>Hạn duyệt</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
                        <tbody>
                            @forelse ($pendingMenuItems as $menu)
                                @php($menuKey = $menu->serve_date->format('Ymd'))
                                <tr data-filter-item data-filter-date="{{ $menu->serve_date->toDateString() }}">
                                    <td class="text-nowrap fw-semibold">{{ $menu->serve_date->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="admin-menu-preview">
                                            <span><strong>Ca trưa:</strong> {{ $menu->dishes ?: 'Chưa cập nhật' }}</span>
                                        </div>
                                    </td>
                                    <td>{{ $menu->submitter?->full_name ?: 'Bếp' }}<small class="d-block text-muted">{{ $menu->submitted_at?->format('d/m/Y H:i') ?: '—' }}</small></td>
                                    <td class="text-nowrap {{ $menu->approval_deadline?->isPast() ? 'text-danger' : '' }}">{{ $menu->approval_deadline?->format('d/m/Y H:i') ?: '—' }}@if ($menu->approval_deadline?->isPast())<small class="d-block">Trễ hạn mềm, vẫn có thể duyệt</small>@endif</td>
                                    <td><span class="badge {{ $menuStatusClasses[$menu->status] ?? 'text-bg-secondary' }}">{{ $menuStatusLabels[$menu->status] ?? $menu->status }}</span></td>
                                    <td>
                                        @if ($menu->status === 'pending')
                                            <div class="d-flex flex-wrap gap-2">
                                                <button class="btn btn-success btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#approve-menu-{{ $menuKey }}">
                                                    <i class="bi bi-check2 me-1"></i>Duyệt
                                                </button>
                                                <button class="btn btn-outline-danger btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#reject-menu-{{ $menuKey }}">
                                                    <i class="bi bi-x-lg me-1"></i>Không duyệt
                                                </button>
                                            </div>

                                            <div class="modal fade" id="approve-menu-{{ $menuKey }}" tabindex="-1" aria-labelledby="approve-menu-title-{{ $menuKey }}" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <form method="POST" action="{{ route('admin.menus.approve', $menu->serve_date->toDateString()) }}">
                                                            @csrf
                                                            <div class="modal-header">
                                                                <h2 class="modal-title fs-5" id="approve-menu-title-{{ $menuKey }}">Duyệt thực đơn {{ $menu->serve_date->format('d/m/Y') }}</h2>
                                                                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <p class="mb-0">Bạn xác nhận phê duyệt thực đơn ngày {{ $menu->serve_date->format('d/m/Y') }} để áp dụng cho nhân viên?</p>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                                                <button class="btn btn-success" type="submit">Duyệt thực đơn</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="modal fade" id="reject-menu-{{ $menuKey }}" tabindex="-1" aria-labelledby="reject-menu-title-{{ $menuKey }}" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <form method="POST" action="{{ route('admin.menus.reject', $menu->serve_date->toDateString()) }}">
                                                            @csrf
                                                            <div class="modal-header">
                                                                <h2 class="modal-title fs-5" id="reject-menu-title-{{ $menuKey }}">Không duyệt thực đơn {{ $menu->serve_date->format('d/m/Y') }}</h2>
                                                                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                                            </div>
                                                            <div class="modal-body">
                                                                <label class="form-label" for="rejection-reason-{{ $menuKey }}">Lý do không duyệt</label>
                                                                <textarea class="form-control" id="rejection-reason-{{ $menuKey }}" name="rejection_reason" rows="3" required>{{ old('rejection_reason') }}</textarea>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                                                <button class="btn btn-outline-danger" type="submit">Gửi phản hồi</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        @else
                                            <span class="small text-muted">Không cần xử lý</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="admin-empty-cell"><i class="bi bi-calendar2-x"></i><span>Không có thực đơn chờ duyệt.</span></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @else
            <section class="card admin-panel-card">
                <div class="card-header admin-panel-heading">
                    <div><span class="admin-panel-icon admin-panel-icon-amber"><i class="bi bi-sliders"></i></span><span><strong>Điều chỉnh suất ăn</strong><small>Mở biểu mẫu để bật / tắt suất ngoài hạn</small></span></div>
                    <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#meal-override-modal">
                        <i class="bi bi-arrow-repeat me-1"></i>Điều chỉnh suất
                    </button>
                </div>
            </section>

            <div class="modal fade" id="meal-override-modal" tabindex="-1" aria-labelledby="meal-override-title" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.meals.override') }}">
                            @csrf
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="meal-override-title">Điều chỉnh suất ăn</h2>
                                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label for="override_student_id" class="form-label">Mã nhân viên</label>
                                    <input id="override_student_id" class="form-control" name="student_id" value="{{ old('student_id') }}" required>
                                </div>
                                <div class="mb-3">
                                    <label for="override_date" class="form-label">Ngày áp dụng <span class="text-muted fw-normal">(mặc định ngày mai)</span></label>
                                    <input id="override_date" class="form-control" type="date" name="date" value="{{ old('date') }}">
                                </div>
                                <div>
                                    <label for="override_action" class="form-label">Thao tác</label>
                                    <select id="override_action" class="form-select" name="action" required>
                                        <option value="on" @selected(old('action', 'on') === 'on')>Bật suất</option>
                                        <option value="off" @selected(old('action') === 'off')>Tắt suất</option>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                <button class="btn btn-primary" type="submit">Áp dụng điều chỉnh</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif
    </div>
@endsection

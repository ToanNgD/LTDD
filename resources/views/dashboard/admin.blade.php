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
                        <thead><tr><th><input class="form-check-input" type="checkbox" aria-label="Chọn tất cả" data-select-all-menus></th><th>Ngày</th><th>Thực đơn</th><th>Người gửi</th><th>Hạn chốt</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
                        <tbody>
                            @forelse ($pendingMenuItems as $menu)
                                @php($menuKey = $menu->serve_date->format('Ymd'))
                                <tr data-filter-item data-filter-date="{{ $menu->serve_date->toDateString() }}">
                                    <td><input class="form-check-input" type="checkbox" name="dates[]" value="{{ $menu->serve_date->toDateString() }}" form="approve-batch-form" aria-label="Chọn thực đơn {{ $menu->serve_date->format('d/m/Y') }}" data-menu-checkbox></td>
                                    <td class="text-nowrap fw-semibold">{{ $menu->serve_date->format('d/m/Y') }}@if ($menu->is_late_submit)<span class="badge text-bg-warning d-block mt-1">Gửi trễ</span>@endif</td>
                                    <td>
                                        <div class="admin-menu-preview">
                                            <span><strong>Ca trưa:</strong> {{ $menu->dishes ?: 'Chưa cập nhật' }}</span>
                                        </div>
                                    </td>
                                    <td>{{ $menu->submitter?->full_name ?: 'Bếp' }}<small class="d-block text-muted">{{ $menu->submitted_at?->format('d/m/Y H:i') ?: '—' }}</small></td>
                                    <td class="text-nowrap {{ $menu->approval_deadline?->isPast() ? 'text-danger' : '' }}">{{ $menu->approval_deadline?->format('d/m/Y H:i') ?: '—' }}@if ($menu->approval_deadline?->isPast())<small class="d-block">Đã qua hạn chốt, không thể duyệt</small>@endif</td>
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
                                <tr><td colspan="7" class="admin-empty-cell"><i class="bi bi-calendar2-x"></i><span>Không có thực đơn chờ duyệt.</span></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($pendingMenuItems->isNotEmpty())
                    <form id="approve-batch-form" method="POST" action="{{ route('admin.menus.approve-batch') }}" class="p-3 border-top d-flex gap-2 align-items-center" onsubmit="return confirm('Duyệt các thực đơn đã chọn? Hệ thống xử lý và báo kết quả từng ngày.')">
                        @csrf
                        <button class="btn btn-success" type="submit"><i class="bi bi-check2-all me-1"></i>Duyệt các ngày đã chọn</button>
                        <span class="small text-muted">Từ chối thực hiện từng ngày kèm lý do bắt buộc. Sau 17:00 thứ Bảy, bản Chờ duyệt chuyển Hết hạn duyệt và áp dụng thực đơn dự phòng.</span>
                    </form>
                @endif
            </section>

            @include('admin.partials.change-requests')
        @endif
    </div>
@endsection

@push('scripts')
<script>
    document.querySelector('[data-select-all-menus]')?.addEventListener('change', (event) => {
        document.querySelectorAll('[data-menu-checkbox]').forEach((box) => { box.checked = event.target.checked; });
    });
</script>
@endpush

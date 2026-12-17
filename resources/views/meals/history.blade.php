@extends('layouts.app')

@section('title', 'Nhật ký suất ăn | QLBA CPC1')

@section('content')
    @php
        $mealTypeLabels = [
            'lunch' => 'Bữa trưa',
        ];
        $actionLabels = [
            'registered' => 'Đăng ký',
            'cancelled' => 'Hủy suất',
            'edited' => 'Hoàn tác check-in',
            'checked_in' => 'Đã check-in',
            'no_show' => 'No-show',
            'transferred' => 'Nhận suất nhượng',
            'admin_override' => 'Quản trị điều chỉnh',
        ];
        $statusLabels = [
            'none' => 'Chưa có',
            'registered' => 'Đã đăng ký',
            'checked_in' => 'Đã check-in',
            'no_show' => 'Vắng mặt',
            'cancelled' => 'Đã hủy',
            'transferred' => 'Đã nhượng',
        ];
        $statusClasses = [
            'none' => 'text-bg-light border',
            'registered' => 'text-bg-primary',
            'checked_in' => 'text-bg-success',
            'no_show' => 'text-bg-danger',
            'cancelled' => 'text-bg-secondary',
        ];
    @endphp

    <div class="portal-page" data-list-filter>
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-journal-check me-1"></i>Nhật ký cá nhân</span>
                    <h1 class="portal-title">Lịch sử suất ăn</h1>
                    <p class="portal-subtitle">Theo dõi toàn bộ lịch sử đăng ký, hủy suất và thay đổi trạng thái check-in.</p>
                </div>
            </div>
            <div class="portal-header-actions">
                <span class="portal-status-pill">
                    <i class="bi bi-list-ul"></i>
                    <span>{{ number_format($history->total()) }} bản ghi</span>
                </span>
                <a class="btn btn-outline-primary" href="{{ route('employee.dashboard') }}">
                    <i class="bi bi-arrow-left me-1"></i>Bảng điều khiển
                </a>
            </div>
        </header>

        <form class="list-filter-bar list-filter-bar--history card portal-panel mb-3" method="GET" action="{{ route('employee.meals.history') }}">
            <div class="flex-grow-1">
                <label class="form-label" for="history_search">Tìm ghi chú</label>
                <input class="form-control" id="history_search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nội dung ghi chú" data-filter-control="search">
            </div>
            <div>
                <label class="form-label" for="history_action">Thao tác</label>
                <select class="form-select" id="history_action" name="action" data-filter-control="action">
                    <option value="all" @selected(($filters['action'] ?? 'all') === 'all')>Tất cả thao tác</option>
                    @foreach ($actionLabels as $action => $label)
                        <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="history_from">Từ ngày ăn</label>
                <input class="form-control" id="history_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" data-filter-control="date_from">
            </div>
            <div>
                <label class="form-label" for="history_to">Đến ngày ăn</label>
                <input class="form-control" id="history_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" data-filter-control="date_to">
            </div>
            <div class="list-filter-actions">
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button>
                <a class="btn btn-outline-secondary" href="{{ route('employee.meals.history') }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i><span class="visually-hidden">Xóa bộ lọc</span></a>
            </div>
        </form>

        <section class="card portal-panel">
            <div class="card-header portal-panel-heading">
                <div class="portal-panel-heading-title">
                    <span class="portal-panel-icon"><i class="bi bi-table"></i></span>
                    <span>
                        <strong>Chi tiết thay đổi suất ăn</strong>
                        <small>Hiển thị {{ $history->firstItem() ?? 0 }}–{{ $history->lastItem() ?? 0 }} trên {{ number_format($history->total()) }} bản ghi</small>
                    </span>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table portal-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Ngày ăn</th>
                            <th>Ca ăn</th>
                            <th>Thao tác</th>
                            <th>Chuyển trạng thái</th>
                            <th>Ghi chú</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($history as $item)
                            <tr data-filter-item data-filter-date="{{ $item->meal_date?->toDateString() }}" data-filter-action="{{ $item->action_group }}">
                                <td class="text-nowrap text-muted">{{ $item->created_at?->format('d/m/Y H:i') ?: '—' }}</td>
                                <td class="fw-semibold text-nowrap">{{ $item->meal_date?->format('d/m/Y') ?: '—' }}</td>
                                <td>{{ $mealTypeLabels[$item->meal_type] ?? ($item->meal_type ?: '—') }}</td>
                                <td>
                                    <span class="badge text-bg-light border">{{ $item->action_label }}</span>
                                </td>
                                <td>
                                    <div class="d-inline-flex align-items-center gap-1 flex-wrap">
                                        <span class="badge rounded-pill {{ $statusClasses[$item->previous_status] ?? 'text-bg-light border' }}">
                                            {{ $statusLabels[$item->previous_status] ?? ($item->previous_status ?: '—') }}
                                        </span>
                                        <i class="bi bi-arrow-right small text-muted"></i>
                                        <span class="badge rounded-pill {{ $statusClasses[$item->new_status] ?? 'text-bg-secondary' }}">
                                            {{ $statusLabels[$item->new_status] ?? ($item->new_status ?: '—') }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-muted">{{ $item->reason ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <div class="portal-empty-state">
                                        <i class="bi bi-clock-history"></i>
                                        <strong>Chưa có lịch sử suất ăn</strong>
                                        <span class="small">Các thao tác đăng ký, hủy hoặc check-in sẽ được lưu tại đây.</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        @if ($history->hasPages())
            <div class="admin-pagination mt-3">{{ $history->links('pagination::bootstrap-5') }}</div>
        @endif
    </div>
@endsection

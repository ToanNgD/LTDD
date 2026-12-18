@extends('layouts.app')

@section('title', 'Lịch sử suất ăn | QLBA CPC1')

@section('content')
    @php
        $statusLabels = \App\Models\MealRegistration::STATUS_LABELS;
        $statusClasses = [
            'registered' => 'text-bg-primary',
            'checked_in' => 'text-bg-success',
            'no_show' => 'text-bg-danger',
            'cancelled' => 'text-bg-secondary',
            'transferred' => 'text-bg-info',
        ];
        $hasFilters = collect($filters)->filter(fn ($value) => $value !== null && $value !== '' && $value !== 'all')->isNotEmpty();
    @endphp

    <div class="portal-page">
        @include('layouts.partials.page-tabs', ['set' => 'my-meals'])
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    <i class="bi bi-clock-history"></i>
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-journal-check me-1"></i>Nhật ký cá nhân</span>
                    <h1 class="portal-title">Lịch sử suất ăn</h1>
                    <p class="portal-subtitle">Danh sách suất ăn của bạn. Bấm vào một dòng để xem chi tiết suất ăn đó.</p>
                </div>
            </div>
            <div class="portal-header-actions">
                <a class="btn btn-outline-primary" href="{{ route('employee.dashboard') }}">
                    <i class="bi bi-arrow-left me-1"></i>Bảng điều khiển
                </a>
            </div>
        </header>

        {{-- Bộ lọc nằm ngay dưới tiêu đề trang. --}}
        <form class="list-filter-bar list-filter-bar--history card portal-panel mb-3" method="GET" action="{{ route('employee.meals.history') }}">
            <div>
                <label class="form-label" for="history_month">Tháng</label>
                <select class="form-select" id="history_month" name="month">
                    <option value="">Tất cả các tháng</option>
                    @foreach ($monthOptions as $monthOption)
                        <option value="{{ $monthOption->format('Y-m') }}" @selected(($filters['month'] ?? '') === $monthOption->format('Y-m'))>Tháng {{ $monthOption->format('m/Y') }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="history_status">Trạng thái</label>
                <select class="form-select" id="history_status" name="status">
                    <option value="all">Tất cả trạng thái</option>
                    @foreach ($statusLabels as $status => $label)
                        <option value="{{ $status }}" @selected(($filters['status'] ?? '') === $status)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="history_from">Từ ngày ăn</label>
                <input class="form-control" id="history_from" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}">
            </div>
            <div>
                <label class="form-label" for="history_to">Đến ngày ăn</label>
                <input class="form-control" id="history_to" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}">
            </div>
            <div class="list-filter-actions">
                <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button>
                <a class="btn btn-outline-secondary" href="{{ route('employee.meals.history') }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i><span class="visually-hidden">Xóa bộ lọc</span></a>
            </div>
        </form>

        {{-- UC-4.3: mỗi dòng là một suất; xem QR, cấp lại khi mất/lộ, hủy hoặc đổi ngày ngay trên dòng. --}}
        <section class="card portal-panel" aria-label="Lịch sử suất ăn">
            <div class="table-responsive">
                <table class="table portal-table align-middle mb-0">
                    <thead><tr><th>Thứ, ngày</th><th>Ca ăn</th><th>Trạng thái</th><th>Nguồn</th><th class="text-end">Thao tác</th></tr></thead>
                    <tbody>
                        @forelse ($meals as $meal)
                            <tr class="is-clickable-row" data-row-modal="#history-detail-{{ $meal->id }}" tabindex="0" title="Bấm để xem chi tiết suất ăn">
                                <td class="fw-semibold text-nowrap">{{ \App\Support\VnDate::label($meal->serve_date) }}</td>
                                <td>Bữa trưa</td>
                                <td><span class="badge rounded-pill {{ $statusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $statusLabels[$meal->status] ?? $meal->status }}</span>
                                    @if ($meal->checkin?->checked_at)<small class="d-block text-muted">Nhận lúc {{ $meal->checkin->checked_at->format('H:i') }}{{ $meal->checkin->is_override ? ' (ghi đè)' : '' }}</small>@endif
                                </td>
                                <td class="small">{{ $meal->source === 'transfer' ? 'Nhận từ nhượng suất' : 'Tự đăng ký' }}</td>
                                <td class="text-end">@include('meals.partials.meal-actions', ['meal' => $meal, 'prefix' => 'history'])</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5">
                                    <div class="portal-empty-state">
                                        <i class="bi bi-clock-history"></i>
                                        <strong>{{ $hasFilters ? 'Không có suất ăn phù hợp với bộ lọc' : 'Chưa có lịch sử suất ăn' }}</strong>
                                        <span class="small">{{ $hasFilters ? 'Thử đổi tháng, trạng thái hoặc khoảng ngày.' : 'Suất ăn bạn đăng ký sẽ hiển thị tại đây.' }}</span>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($meals->hasPages())
                <div class="table-pagination">{{ $meals->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
            @endif
        </section>

        @include('meals.partials.meal-modals', ['modalMeals' => $meals->getCollection(), 'mealDetails' => $mealDetails, 'prefix' => 'history'])
    </div>
    @include('meals.partials.feedback-modal')
@endsection

@push('scripts')
    @vite('resources/js/qr.js')
@endpush

@extends('layouts.app')

@section('title', 'Bếp | QLBA CPC1')

@section('content')
    @php
        $mealStatusLabels = [
            'registered' => 'Chờ check-in',
            'checked_in' => 'Đã check-in',
            'no_show' => 'No-show',
            'cancelled' => 'Đã hủy',
        ];
        $mealStatusClasses = [
            'registered' => 'text-bg-warning',
            'checked_in' => 'text-bg-success',
            'no_show' => 'text-bg-danger',
            'cancelled' => 'text-bg-secondary',
        ];
        $mealTypeLabels = ['lunch' => 'Bữa trưa'];
        $kitchenPageTitles = [
            'overview' => 'Tổng quan',
            'checkin' => 'Check-in suất ăn',
            'attendance' => 'Danh sách suất ăn',
            'menu' => 'Thực đơn',
        ];

        $totalActive = max(0, (int) $mealStats['registered']);
        $checkedInCount = (int) $mealStats['checkedIn'];
        $checkinRate = $totalActive > 0 ? (int) round(($checkedInCount / $totalActive) * 100) : 0;
        $defaultShift = old('meal_type', 'lunch');
        $editMenu = $editMenu ?? null;
    @endphp

    <div class="portal-page portal-page--kitchen kitchen-dashboard" data-list-filter>
        @if (in_array($screen, ['checkin', 'attendance'], true))
            @include('layouts.partials.page-tabs', ['set' => 'kitchen-service'])
        @endif
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    <i class="bi bi-fire"></i>
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-shop me-1"></i>Khu vực nhân viên bếp</span>
                    <h1 class="portal-title">{{ $kitchenPageTitles[$screen] ?? 'Khu vực bếp' }}</h1>
                    <p class="portal-subtitle">Check-in suất ăn theo ca, kiểm soát no-show và lập thực đơn trình duyệt.</p>
                </div>
            </div>
            <div class="portal-header-actions">
                <span class="portal-status-pill portal-status-pill--kitchen">
                    <i class="bi bi-calendar3"></i>
                    <span>{{ \App\Support\VnDate::label(today()) }}</span>
                </span>
            </div>
        </header>

        @if ($screen === 'overview')
        @include('reports.partials.day-stats', ['stats' => $todayStats, 'title' => 'Suất ăn hôm nay', 'collapsible' => true])
        @include('reports.partials.day-stats', ['stats' => $tomorrowStats, 'title' => 'Ngày mai', 'collapsible' => true, 'collapsed' => true])

        <div class="kitchen-progress-bar-wrap mb-4">
            <div class="d-flex justify-content-between align-items-center small mb-2">
                <span class="fw-semibold"><i class="bi bi-activity me-1 text-success"></i>Tiến độ phục vụ hôm nay</span>
                <span class="fw-bold">{{ $checkedInCount }} / {{ $totalActive }} suất ({{ $checkinRate }}%)</span>
            </div>
            <div class="kitchen-progress-track" role="progressbar" aria-valuenow="{{ $checkinRate }}" aria-valuemin="0" aria-valuemax="100">
                <div class="kitchen-progress-fill" style="width: {{ $checkinRate }}%"></div>
            </div>
        </div>

        @if ($notifications->isNotEmpty())
            <section class="mb-4" aria-label="Thông báo thực đơn">
                @foreach ($notifications as $notification)
                    <div class="alert alert-info d-flex justify-content-between align-items-start gap-3 mb-2 shadow-sm">
                        <div class="d-flex gap-2 align-items-start">
                            <i class="bi bi-bell-fill mt-1"></i>
                            <div>
                                <strong>{{ $notification->title }}</strong>
                                <div class="small pre-line">{{ $notification->message }}</div>
                            </div>
                        </div>
                    </div>
                @endforeach
            </section>
        @endif
        @endif

        <div class="row g-4 align-items-start">
            <div class="col-12 d-flex flex-column gap-4">
                @if ($screen === 'checkin')
                @include('kitchen.partials.checkin')
                @endif

                @if ($screen === 'attendance')
                <p class="small text-muted mb-0">No-show được hệ thống cập nhật tự động sau {{ $noShowCutoff->format('H:i') }} đối với suất chưa nhận. Ghi đè No-show chỉ thực hiện trong ngày ăn khi đã giao khay nhưng thiếu ghi nhận, hoặc còn khay để giao ngay cho người đến muộn. Không có thao tác hoàn tác check-in.</p>
                <section class="card portal-panel" id="today-attendance">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-list-check"></i></span>
                            <span>
                                <strong>Danh sách suất ăn hôm nay</strong>
                                <small>Tìm nhanh theo tên, mã NV hoặc lọc theo trạng thái / ca ăn</small>
                            </span>
                        </div>
                        <span class="badge rounded-pill text-bg-success" id="attendanceVisibleBadge">{{ $todayMeals->count() }} suất</span>
                    </div>

                    {{-- 6.2: ngày và ca đang xử lý, thời điểm cập nhật gần nhất và nút tải lại để Bếp đối chiếu số liệu. --}}
                    <div class="attendance-context">
                        <span><i class="bi bi-calendar-event me-1"></i><strong>{{ \App\Support\VnDate::label(today()) }}</strong></span>
                        <span><i class="bi bi-sun me-1"></i>Ca trưa · phát suất {{ $shiftStart->format('H:i') }}–{{ $noShowCutoff->format('H:i') }}</span>
                        <span class="text-muted"><i class="bi bi-clock-history me-1"></i>Cập nhật lúc {{ $todayStats['updated_at']->format('H:i:s d/m/Y') }}</span>
                        <a class="btn btn-sm btn-outline-primary ms-auto" href="{{ request()->fullUrl() }}"><i class="bi bi-arrow-clockwise me-1"></i>Tải lại dữ liệu</a>
                    </div>

                    <div class="kitchen-filter-bar">
                        <div class="kitchen-filter-pills" role="group" aria-label="Lọc danh sách suất ăn">
                            <button type="button" class="kitchen-filter-pill active" data-attendance-filter="all">Tất cả</button>
                            <button type="button" class="kitchen-filter-pill" data-attendance-filter="status:registered">Chờ check-in</button>
                            <button type="button" class="kitchen-filter-pill" data-attendance-filter="status:checked_in">Đã check-in</button>
                            <button type="button" class="kitchen-filter-pill" data-attendance-filter="status:no_show">No-show</button>
                            <button type="button" class="kitchen-filter-pill" data-attendance-filter="shift:lunch">Bữa trưa</button>
                        </div>
                        <div style="min-width: 210px; flex: 1 1 210px; max-width: 280px;">
                            <input type="search" id="attendanceSearch" class="form-control form-control-sm" maxlength="100" placeholder="Tìm tên, email hoặc mã NV...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table portal-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nhân viên</th>
                                    <th>Mã NV</th>
                                    <th>Ca ăn</th>
                                    <th>Trạng thái</th>
                                    <th class="text-end">Thao tác</th>
                                </tr>
                            </thead>
                            <tbody id="attendanceTableBody">
                                @forelse ($todayMeals as $meal)
                                    @php
                                        $empName = $meal->user?->full_name ?: $meal->user?->email;
                                        $empCode = $meal->user?->employee_code ?: '';
                                        $searchHaystack = mb_strtolower(trim($empName.' '.($meal->user?->email ?? '').' '.$empCode));
                                    @endphp
                                    <tr
                                        data-attendance-row
                                        data-status="{{ $meal->status }}"
                                        data-shift="{{ $meal->shift }}"
                                        data-search="{{ $searchHaystack }}"
                                    >
                                        <td>
                                            <div class="fw-semibold">{{ $empName }}</div>
                                            <div class="small text-muted">{{ $meal->user?->email }}</div>
                                        </td>
                                        <td><span class="badge text-bg-light border">{{ $empCode ?: '—' }}</span></td>
                                        <td>{{ $mealTypeLabels[$meal->shift] ?? $meal->shift }}</td>
                                        <td>
                                            <span class="badge rounded-pill {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">
                                                {{ $mealStatusLabels[$meal->status] ?? $meal->status }}
                                            </span>
                                            @if ($meal->checkin?->checked_at)
                                                <div class="small text-muted mt-1">{{ $meal->checkin->checked_at->format('H:i') }}</div>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if ($meal->status === 'checked_in')
                                                <span class="small text-muted">{{ $meal->checkin?->is_override ? 'Đã ghi đè No-show' : ($meal->checkin?->method === 'manual' ? 'Thủ công' : 'QR') }}</span>
                                            @elseif ($meal->status === 'registered' && $empCode !== '')
                                                <a class="btn btn-sm btn-outline-success" href="{{ route('kitchen.screens.show', ['screen' => 'checkin', 'employee_code' => $empCode]) }}">
                                                    <i class="bi bi-box-arrow-in-up me-1"></i>Check-in thủ công
                                                </a>
                                            @elseif ($meal->status === 'no_show' && $meal->user?->status === 'active' && $meal->serve_date->isToday())
                                                <details class="text-start no-show-reconciliation">
                                                    <summary class="text-primary">Ghi đè No-show</summary>
                                                    <form method="POST" action="{{ route('kitchen.checkins.override-no-show', $meal) }}" class="mt-2">
                                                        @csrf
                                                        <label for="override-type-{{ $meal->id }}" class="form-label">Loại ghi đè</label>
                                                        <select id="override-type-{{ $meal->id }}" class="form-select mb-2" name="override_type" required>
                                                            <option value="">Chọn loại</option>
                                                            @foreach ($overrideTypes as $value => $label)
                                                                <option value="{{ $value }}">{{ $label }}</option>
                                                            @endforeach
                                                        </select>
                                                        <label for="late-reason-{{ $meal->id }}" class="form-label">Lý do</label>
                                                        <textarea id="late-reason-{{ $meal->id }}" class="form-control mb-2" name="reason" maxlength="1000" rows="2" required placeholder="Nêu căn cứ xác minh">{{ old('reason') }}</textarea>
                                                        <div class="form-check mb-2">
                                                            <input id="late-confirm-{{ $meal->id }}" type="checkbox" class="form-check-input" name="confirmed_received" value="1" required>
                                                            <label for="late-confirm-{{ $meal->id }}" class="form-check-label small">Đã đối chiếu đúng chủ suất, chưa có lần nhận hợp lệ; không cấp suất/QR mới và không phát thêm khay nếu đã nhận.</label>
                                                        </div>
                                                        <button type="submit" class="btn btn-sm btn-outline-primary" onclick="return confirm('Xác nhận ghi đè No-show cho suất này? Mỗi suất chỉ ghi đè một lần.')">Xác nhận ghi đè</button>
                                                    </form>
                                                </details>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5">
                                            <div class="portal-empty-state">
                                                <i class="bi bi-clipboard2-check"></i>
                                                <span>Chưa có suất ăn nào được đăng ký hôm nay.</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                                <tr class="d-none" data-attendance-empty>
                                    <td colspan="5">
                                        <div class="portal-empty-state">
                                            <i class="bi bi-clipboard2-check"></i>
                                            <span data-attendance-empty-text>Không có suất phù hợp.</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
                @endif
            </div>

            <aside class="col-12 d-flex flex-column gap-4">
                @if ($screen === 'menu')
                    @include('kitchen.partials.menu-screen')
                @endif
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const filterButtons = document.querySelectorAll('[data-attendance-filter]');
    const searchInput = document.getElementById('attendanceSearch');
    const rows = document.querySelectorAll('[data-attendance-row]');
    const visibleBadge = document.getElementById('attendanceVisibleBadge');
    const emptyRow = document.querySelector('[data-attendance-empty]');
    const emptyText = document.querySelector('[data-attendance-empty-text]');
    const emptyMessages = {
        'status:registered': 'Không có suất chờ check-in trong ngày.',
        'status:checked_in': 'Chưa có suất nào đã check-in trong ngày.',
        'status:no_show': 'Không có suất No-show trong ngày.',
    };
    const tableWrap = rows[0]?.closest('.table-responsive');
    const pager = rows.length && window.AppPager ? window.AppPager.create([...rows], tableWrap, 20) : null;
    const initialStatus = @json(request()->query('status', 'all'));
    let activeFilter = initialStatus === 'all' ? 'all' : `status:${initialStatus}`;

    const applyAttendanceFilter = () => {
        const normalizeSearchText = (value) => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLocaleLowerCase('vi').trim();
        const query = normalizeSearchText(searchInput?.value);
        let visibleCount = 0;
        const matched = [];

        rows.forEach((row) => {
            const status = row.dataset.status || '';
            const shift = row.dataset.shift || '';
            const haystack = normalizeSearchText(row.dataset.search || '');

            let matchesFilter = true;
            if (activeFilter.startsWith('status:')) {
                matchesFilter = status === activeFilter.slice(7);
            } else if (activeFilter.startsWith('shift:')) {
                const targetShift = activeFilter.slice(6);
                matchesFilter = shift === targetShift;
            }

            const matchesQuery = query === '' || haystack.includes(query);
            const show = matchesFilter && matchesQuery;
            row.classList.toggle('d-none', !show);
            if (show) {
                visibleCount++;
                matched.push(row);
            }
        });

        if (visibleBadge) {
            visibleBadge.textContent = `${visibleCount} suất`;
        }
        // Danh sách trống theo bộ lọc: báo rõ, ví dụ "Không có suất No-show trong ngày."
        if (emptyRow && rows.length) {
            emptyRow.classList.toggle('d-none', visibleCount > 0);
            emptyText.textContent = query !== '' ? 'Không tìm thấy suất phù hợp với từ khóa.' : (emptyMessages[activeFilter] || 'Không có suất phù hợp.');
        }
        pager?.update(matched);
    };

    filterButtons.forEach((btn) => {
        btn.addEventListener('click', () => {
            activeFilter = btn.dataset.attendanceFilter || 'all';
            filterButtons.forEach((item) => item.classList.toggle('active', item === btn));
            applyAttendanceFilter();
        });
    });

    searchInput?.addEventListener('input', applyAttendanceFilter);
    filterButtons.forEach((button) => button.classList.toggle('active', button.dataset.attendanceFilter === activeFilter));
    applyAttendanceFilter();
});
</script>
@endpush

@if ($screen === 'checkin')
    @push('scripts')
        @vite('resources/js/qr.js')
    @endpush
@endif

@extends('layouts.app')

@section('title', 'Báo cáo suất ăn | QLBA CPC1')

@section('content')
    <div class="admin-page" data-list-filter>
        @php
            $statusTotal = max(1, $totals['registered'] + $totals['cancelled'] + $totals['transferred']);
            $timelineMaximum = max(1, $timeline->max('registered'), $timeline->max('cancelled'));
            $registeredShare = round($totals['registered'] / $statusTotal * 100, 1);
            $cancelledShare = round($totals['cancelled'] / $statusTotal * 100, 1);
            $transferredShare = round($totals['transferred'] / $statusTotal * 100, 1);
        @endphp
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-bar-chart-line me-1"></i>Báo cáo vận hành</span>
                <h1 class="admin-page-title">Báo cáo suất ăn</h1>
                <p class="admin-page-subtitle">Tổng hợp đăng ký, check-in, No-show, hủy và nhượng suất theo kỳ.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-calendar-range"></i><span>{{ $periodLabel }}</span></div>
        </header>

        <form class="card admin-panel-card admin-report-filter mb-4" method="GET" action="{{ route($routePrefix.'.reports.index') }}" id="report-filter-form">
            <div class="card-body">
                <div class="report-filter-grid">
                    <div class="report-filter-field">
                        <label for="report_period" class="form-label">Kỳ báo cáo</label>
                        <select id="report_period" class="form-select" name="period">
                            <option value="daily" @selected($period === 'daily')>Ngày</option>
                            <option value="weekly" @selected($period === 'weekly')>Tuần</option>
                            <option value="monthly" @selected($period === 'monthly')>Tháng</option>
                            <option value="quarterly" @selected($period === 'quarterly')>Quý</option>
                            <option value="yearly" @selected($period === 'yearly')>Năm</option>
                            <option value="custom" @selected($period === 'custom')>Khoảng ngày tùy chọn</option>
                        </select>
                    </div>
                    <div class="report-filter-field" id="report-reference-date">
                        <label for="report_date" class="form-label">Ngày tham chiếu</label>
                        <input id="report_date" class="form-control" type="date" name="date" value="{{ $filters['date'] }}">
                    </div>
                    <div class="report-filter-field d-none" id="report-from-date">
                        <label for="report_from" class="form-label">Từ ngày</label>
                        <input id="report_from" class="form-control" type="date" name="from" value="{{ $filters['from'] }}" disabled>
                    </div>
                    <div class="report-filter-field d-none" id="report-to-date">
                        <label for="report_to" class="form-label">Đến ngày</label>
                        <input id="report_to" class="form-control" type="date" name="to" value="{{ $filters['to'] }}" disabled>
                    </div>
                    <div class="report-filter-field">
                        <label for="report_employee_code" class="form-label">Mã nhân viên</label>
                        <input id="report_employee_code" class="form-control" name="employee_code" value="{{ $filters['employee_code'] }}" maxlength="100" placeholder="Nhập mã nhân viên">
                    </div>
                    <div class="report-filter-field">
                        <label for="report_department" class="form-label">Phòng ban</label>
                        <select id="report_department" class="form-select" name="department_id">
                            <option value="">Tất cả phòng ban</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected((string) $filters['department_id'] === (string) $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="report-filter-actions">
                        <button class="btn btn-sm btn-primary" type="submit">Lọc</button>
                        @if ($canExport)
                            <a class="btn btn-sm btn-outline-success" href="{{ route('admin.reports.export', $filters) }}">Xuất CSV</a>
                        @endif
                    </div>
                </div>
            </div>
        </form>

        <p class="small text-muted mb-2">Cập nhật lúc {{ $updatedAt->format('H:i:s d/m/Y') }} sau khi đồng bộ trạng thái theo thời gian. Kỳ: {{ $periodLabel }} ({{ \Illuminate\Support\Carbon::parse($startDate)->format('d/m/Y') }} – {{ \Illuminate\Support\Carbon::parse($endDate)->format('d/m/Y') }}).</p>
        @if ($dayStats)
            @include('reports.partials.day-stats', ['stats' => $dayStats, 'title' => 'Báo cáo ngày'])
        @endif
        <div class="admin-kpi-grid admin-report-kpis mb-4">
            <article class="admin-kpi-card admin-kpi-blue"><span class="admin-kpi-icon"><i class="bi bi-egg-fried"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Số chốt (các ngày đã chốt)</span><span class="admin-kpi-value">{{ number_format($totals['locked_total']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-amber"><span class="admin-kpi-icon"><i class="bi bi-hourglass"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Tạm tính (ngày chưa chốt)</span><span class="admin-kpi-value">{{ number_format($totals['provisional']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-violet"><span class="admin-kpi-icon"><i class="bi bi-check2-circle"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đã nhận</span><span class="admin-kpi-value">{{ number_format($totals['checked_in']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-amber"><span class="admin-kpi-icon"><i class="bi bi-hourglass-split"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đang chờ nhận</span><span class="admin-kpi-value">{{ number_format($totals['pending']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-red"><span class="admin-kpi-icon"><i class="bi bi-person-x"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">No-show hiện tại</span><span class="admin-kpi-value">{{ number_format($totals['no_show']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-amber"><span class="admin-kpi-icon"><i class="bi bi-calendar-x"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Hủy trước chốt / sau chốt</span><span class="admin-kpi-value">{{ number_format($totals['cancelled_before']) }} / {{ number_format($totals['cancelled_after']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-green"><span class="admin-kpi-icon"><i class="bi bi-arrow-left-right"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đã nhượng (giao dịch)</span><span class="admin-kpi-value">{{ number_format($totals['transferred']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-violet"><span class="admin-kpi-icon"><i class="bi bi-pencil-square"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Lượt ghi đè No-show</span><span class="admin-kpi-value">{{ number_format($totals['overrides']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-violet"><span class="admin-kpi-icon"><i class="bi bi-people"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Nhân viên có dữ liệu</span><span class="admin-kpi-value">{{ number_format($employeeCount) }}</span></span></article>
        </div>
        <p class="small text-muted">Số chốt chỉ tính các ngày đã qua giờ chốt: đang chờ nhận + đã nhận + No-show hiện tại + hủy sau chốt. Suất của ngày chưa chốt nằm ở Tạm tính, không cộng vào số chốt. Nhượng suất và ghi đè được thống kê riêng, không cộng thêm suất. No-show hiện tại không đồng nhất với số khay lãng phí thực tế.</p>

        <div class="row g-3 mb-4">
            <div class="col-xl-5">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-pie-chart"></i></span><span><strong>Tỷ trọng trạng thái suất</strong></span></div></div>
                    <div class="card-body">
                        <div class="report-pie" role="img" aria-label="Hiệu lực {{ $registeredShare }}%, hủy {{ $cancelledShare }}%, nhượng {{ $transferredShare }}%" style="background: conic-gradient(#2563eb 0% {{ $registeredShare }}%, #ef4444 {{ $registeredShare }}% {{ $registeredShare + $cancelledShare }}%, #8b5cf6 {{ $registeredShare + $cancelledShare }}% {{ $registeredShare + $cancelledShare + $transferredShare }}%, #edf2f8 0%)"></div>
                        <div class="report-share-legend">
                            <span><i class="report-legend-dot report-share-registered"></i>Hiệu lực <strong>{{ $registeredShare }}%</strong> ({{ number_format($totals['registered']) }})</span>
                            <span><i class="report-legend-dot report-share-cancelled"></i>Đã hủy <strong>{{ $cancelledShare }}%</strong> ({{ number_format($totals['cancelled']) }})</span>
                            <span><i class="report-legend-dot report-share-transferred"></i>Đã nhượng <strong>{{ $transferredShare }}%</strong> ({{ number_format($totals['transferred']) }})</span>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-xl-7">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-bar-chart-steps"></i></span><span><strong>Xu hướng suất theo thời gian</strong><small>{{ $periodLabel }}</small></span></div></div>
                    <div class="card-body">
                        <div class="report-timeline-chart" role="img" aria-label="Biểu đồ cột đăng ký và trạng thái theo từng mốc thời gian">
                            @foreach ($timeline as $item)
                                <div class="report-timeline-column" title="{{ $item['label'] }}: {{ $item['registered'] }} đăng ký, {{ $item['checked_in'] }} check-in, {{ $item['no_show'] }} No-show, {{ $item['cancelled'] }} hủy">
                                    <div class="report-timeline-bars">
                                        <span class="report-bar report-bar-registered" style="height: {{ max(0, $item['registered'] / $timelineMaximum * 100) }}%"></span>
                                        <span class="report-bar report-bar-checkin" style="height: {{ max(0, $item['checked_in'] / $timelineMaximum * 100) }}%"></span>
                                        <span class="report-bar report-bar-noshow" style="height: {{ max(0, $item['no_show'] / $timelineMaximum * 100) }}%"></span>
                                        <span class="report-bar report-bar-cancelled" style="height: {{ max(0, $item['cancelled'] / $timelineMaximum * 100) }}%"></span>
                                    </div>
                                    <span class="report-timeline-label">{{ $item['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                        <div class="report-chart-legend"><span><i class="report-legend-dot report-bar-registered"></i>Đăng ký</span><span><i class="report-legend-dot report-bar-checkin"></i>Check-in</span><span><i class="report-legend-dot report-bar-noshow"></i>No-show</span><span><i class="report-legend-dot report-bar-cancelled"></i>Hủy</span></div>
                    </div>
                </section>
            </div>
        </div>

        <section class="card admin-panel-card mb-4">
            <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-calendar2-week"></i></span><span><strong>Tổng hợp theo mốc thời gian</strong></span></div></div>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead><tr><th>Mốc</th><th>Đăng ký</th><th>Check-in</th><th>No-show</th><th>Đã hủy</th><th>Đã nhượng</th></tr></thead>
                    <tbody>
                        @foreach ($timelineRows as $item)
                            <tr><td>{{ $item['label'] }}</td><td>{{ number_format($item['registered']) }}</td><td>{{ number_format($item['checked_in']) }}</td><td>{{ number_format($item['no_show']) }}</td><td>{{ number_format($item['cancelled']) }}</td><td>{{ number_format($item['transferred']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($timelineRows->hasPages())
                <div class="table-pagination">{{ $timelineRows->onEachSide(1)->links('pagination::bootstrap-5') }}</div>
            @endif
        </section>

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-table"></i></span><span><strong>Chi tiết theo nhân viên</strong><small>{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} trên {{ number_format($employeeCount) }} nhân viên</small></span></div><span class="admin-role-badge">15 dòng/trang</span></div>
            <div class="admin-user-filters">
                <label class="form-label" for="report_employee_search">Tìm trong bảng nhân viên</label>
                <input class="form-control" id="report_employee_search" type="search" maxlength="100" placeholder="Tên, mã nhân viên hoặc phòng ban" data-filter-control="search">
            </div>
            <div class="table-responsive">
                <table class="table admin-table admin-report-table align-middle mb-0">
                    <thead><tr><th>Nhân viên</th><th>Mã</th><th>Phòng ban</th><th>Số chốt <small class="fw-normal">(ngày đã chốt)</small></th><th>Tạm tính</th><th>Đã nhận</th><th>No-show</th><th>Hủy trước chốt</th><th>Hủy sau chốt</th><th>Đã nhượng</th><th>Ghi đè</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr data-filter-item><td><strong>{{ $row['name'] }}</strong></td><td>{{ $row['employee_id'] ?: '—' }}</td><td>{{ $row['department'] ?: '—' }}</td><td><span class="admin-report-number">{{ $row['registered'] }}</span></td><td><span class="admin-report-number">{{ $row['provisional'] }}</span></td><td><span class="admin-report-number admin-report-success">{{ $row['checked_in'] }}</span></td><td><span class="admin-report-number admin-report-danger">{{ $row['no_show'] }}</span></td><td>{{ $row['cancelled_before'] }}</td><td>{{ $row['cancelled_after_count'] }}</td><td>{{ $row['transferred'] }}</td><td>{{ $row['overrides'] }}</td></tr>
                        @empty
                            <tr><td colspan="11" class="admin-empty-cell"><i class="bi bi-clipboard2-x"></i><span>Không có dữ liệu trong kỳ này.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $rows->links('pagination::bootstrap-5') }}</div>
            <div class="admin-report-footnote"><i class="bi bi-info-circle me-1"></i>Ghi nhận theo chủ suất hiện tại; người nhượng giữ lịch sử Đã nhượng, không tính đã ăn hoặc No-show. Suất hủy sau chốt vẫn nằm trong số chốt.</div>
        </section>

        {{-- TKE03: thống kê phản hồi --}}
        <section class="card admin-panel-card mt-4">
            <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-chat-square-text"></i></span><span><strong>Thống kê phản hồi</strong><small>Theo ngày gửi trong kỳ</small></span></div></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Tổng phản hồi</div><div class="fs-4 fw-bold">{{ $feedbackStats['total'] }}</div></div></div>
                    @foreach ($feedbackStats['by_status'] as $item)
                        <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">{{ $item['label'] }}</div><div class="fs-4 fw-bold">{{ $item['count'] }}</div></div></div>
                    @endforeach
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Quá hạn (còn mở)</div><div class="fs-4 fw-bold">{{ $feedbackStats['overdue'] }} ({{ $feedbackStats['overdue_open'] }})</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Thời gian xử lý trung bình</div><div class="fs-4 fw-bold">{{ $feedbackStats['avg_hours'] !== null ? $feedbackStats['avg_hours'].' giờ' : '—' }}</div></div></div>
                </div>
                <div class="table-responsive">
                    <table class="table admin-table mb-0"><thead><tr><th>{{ $feedbackStats['bucket_label'] }}</th><th>Tổng</th><th>Đã xử lý</th><th>Quá hạn</th></tr></thead>
                        <tbody>
                        @forelse ($feedbackStats['buckets'] as $bucket)
                            <tr><td>{{ $bucket['label'] }}</td><td>{{ $bucket['total'] }}</td><td>{{ $bucket['resolved'] }}</td><td>{{ $bucket['overdue'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Không có phản hồi trong kỳ.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        @if ($menuStats)
        {{-- TKE04: báo cáo thực đơn (Admin) --}}
        <section class="card admin-panel-card mt-4">
            <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-journal-richtext"></i></span><span><strong>Báo cáo thực đơn</strong><small>Gửi trễ, hết hạn duyệt, áp dụng dự phòng và nguồn thực đơn</small></span></div></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Tuần có gửi trễ</div><div class="fs-4 fw-bold">{{ $menuStats['late_submit_weeks'] }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Ngày gửi trễ</div><div class="fs-4 fw-bold">{{ $menuStats['late_submit_days'] }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Ngày hết hạn duyệt</div><div class="fs-4 fw-bold">{{ $menuStats['expired_days'] }}</div></div></div>
                    <div class="col-6 col-md-3"><div class="border rounded p-2"><div class="small text-muted">Ngày áp dụng dự phòng</div><div class="fs-4 fw-bold">{{ $menuStats['fallback_days'] }}</div></div></div>
                </div>
                <div class="table-responsive">
                    <table class="table admin-table mb-0"><thead><tr><th>Ngày phục vụ</th><th>Nguồn</th><th>Lấy từ ngày</th><th>Món</th></tr></thead>
                        <tbody>
                        @forelse ($menuStats['rows'] as $row)
                            <tr><td>{{ $row['date']->format('d/m/Y') }}</td><td>{{ $row['source'] }}</td><td>{{ $row['source_date']?->format('d/m/Y') ?: '—' }}</td><td class="pre-line">{{ $row['dishes'] }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">Chưa có thực đơn công bố trong kỳ.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </section>
        @endif
    </div>
    <script>
        (() => {
            const period = document.getElementById('report_period');
            const reference = document.getElementById('report-reference-date');
            const from = document.getElementById('report-from-date');
            const to = document.getElementById('report-to-date');
            const fromInput = document.getElementById('report_from');
            const toInput = document.getElementById('report_to');
            const updateDateFields = () => {
                const isCustom = period.value === 'custom';
                reference.classList.toggle('d-none', isCustom);
                from.classList.toggle('d-none', !isCustom);
                to.classList.toggle('d-none', !isCustom);
                fromInput.disabled = !isCustom;
                toInput.disabled = !isCustom;
            };
            period.addEventListener('change', updateDateFields);
            updateDateFields();
        })();
    </script>
@endsection

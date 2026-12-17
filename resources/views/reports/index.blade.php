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

        <form class="card admin-panel-card admin-report-filter mb-4" method="GET" action="{{ route('admin.reports.index') }}" id="report-filter-form">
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
                        <a class="btn btn-sm btn-outline-success" href="{{ route('admin.reports.export', $filters) }}">CSV</a>
                    </div>
                </div>
            </div>
        </form>

        <div class="admin-kpi-grid admin-report-kpis mb-4">
            <article class="admin-kpi-card admin-kpi-blue"><span class="admin-kpi-icon"><i class="bi bi-egg-fried"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Tổng suất đăng ký</span><span class="admin-kpi-value">{{ number_format($totals['registered']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-violet"><span class="admin-kpi-icon"><i class="bi bi-check2-circle"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đã check-in</span><span class="admin-kpi-value">{{ number_format($totals['checked_in']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-red"><span class="admin-kpi-icon"><i class="bi bi-person-x"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">No-show</span><span class="admin-kpi-value">{{ number_format($totals['no_show']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-amber"><span class="admin-kpi-icon"><i class="bi bi-calendar-x"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đã hủy</span><span class="admin-kpi-value">{{ number_format($totals['cancelled']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-green"><span class="admin-kpi-icon"><i class="bi bi-arrow-left-right"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Đã nhượng</span><span class="admin-kpi-value">{{ number_format($totals['transferred']) }}</span></span></article>
            <article class="admin-kpi-card admin-kpi-violet"><span class="admin-kpi-icon"><i class="bi bi-people"></i></span><span class="admin-kpi-copy"><span class="admin-kpi-label">Nhân viên có dữ liệu</span><span class="admin-kpi-value">{{ number_format($employeeCount) }}</span></span></article>
        </div>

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
                        @foreach ($timeline as $item)
                            <tr><td>{{ $item['label'] }}</td><td>{{ number_format($item['registered']) }}</td><td>{{ number_format($item['checked_in']) }}</td><td>{{ number_format($item['no_show']) }}</td><td>{{ number_format($item['cancelled']) }}</td><td>{{ number_format($item['transferred']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-table"></i></span><span><strong>Chi tiết theo nhân viên</strong><small>{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }} trên {{ number_format($employeeCount) }} nhân viên</small></span></div><span class="admin-role-badge">15 dòng/trang</span></div>
            <div class="admin-user-filters">
                <label class="form-label" for="report_employee_search">Tìm trong bảng nhân viên</label>
                <input class="form-control" id="report_employee_search" type="search" maxlength="100" placeholder="Tên, mã nhân viên hoặc phòng ban" data-filter-control="search">
            </div>
            <div class="table-responsive">
                <table class="table admin-table admin-report-table align-middle mb-0">
                    <thead><tr><th>Nhân viên</th><th>Mã</th><th>Phòng ban</th><th>Suất hiệu lực</th><th>Check-in</th><th>No-show</th><th>Đã hủy</th><th>Đã nhượng</th><th>Hủy sau chốt</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr data-filter-item><td><strong>{{ $row['name'] }}</strong></td><td>{{ $row['employee_id'] ?: '—' }}</td><td>{{ $row['department'] ?: '—' }}</td><td><span class="admin-report-number">{{ $row['registered'] }}</span></td><td><span class="admin-report-number admin-report-success">{{ $row['checked_in'] }}</span></td><td><span class="admin-report-number admin-report-danger">{{ $row['no_show'] }}</span></td><td>{{ $row['cancelled'] }}</td><td>{{ $row['transferred'] }}</td><td>{{ $row['cancelled_after_count'] }}</td></tr>
                        @empty
                            <tr><td colspan="9" class="admin-empty-cell"><i class="bi bi-clipboard2-x"></i><span>Không có dữ liệu trong kỳ này.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $rows->links('pagination::bootstrap-5') }}</div>
            <div class="admin-report-footnote"><i class="bi bi-info-circle me-1"></i>Suất bị hủy sau khi bếp chốt số lượng vẫn được tính riêng tại cột “Hủy sau chốt”.</div>
        </section>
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

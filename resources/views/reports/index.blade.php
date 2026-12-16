@extends('layouts.app')

@section('title', 'Báo cáo suất ăn | QLBA CPC1')

@section('content')
    <div class="admin-page" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-bar-chart-line me-1"></i>Báo cáo vận hành</span>
                <h1 class="admin-page-title">Báo cáo suất ăn</h1>
                <p class="admin-page-subtitle">Tổng hợp đăng ký, check-in, vắng mặt và hủy theo nhân viên.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-calendar-month"></i><span>Tháng {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('m/Y') }}</span></div>
        </header>

        <form class="card admin-panel-card admin-report-filter mb-4" method="GET" action="{{ route('admin.reports.index') }}">
            <div class="card-body">
                <div class="row g-3 align-items-end">
                    <div class="col-sm-6 col-lg-3">
                        <label for="report_month" class="form-label">Chọn tháng báo cáo</label>
                        <input id="report_month" class="form-control" type="month" name="month" value="{{ $month }}" required>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <button class="btn btn-primary w-100" type="submit"><i class="bi bi-search me-1"></i>Xem báo cáo</button>
                    </div>
                    <div class="col-lg-3">
                        <a class="btn btn-outline-success w-100" href="{{ route('admin.reports.export', ['month' => $month]) }}"><i class="bi bi-file-earmark-spreadsheet me-1"></i>Xuất CSV</a>
                    </div>
                </div>
            </div>
        </form>

        <div class="admin-kpi-grid admin-report-kpis mb-4">
            <article class="admin-kpi-card admin-kpi-blue">
                <span class="admin-kpi-icon"><i class="bi bi-egg-fried"></i></span>
                <span class="admin-kpi-copy"><span class="admin-kpi-label">Tổng suất đăng ký</span><span class="admin-kpi-value">{{ number_format($totalMeals) }}</span></span>
            </article>
            <article class="admin-kpi-card admin-kpi-violet">
                <span class="admin-kpi-icon"><i class="bi bi-people"></i></span>
                <span class="admin-kpi-copy"><span class="admin-kpi-label">Nhân viên có dữ liệu</span><span class="admin-kpi-value">{{ number_format($rows->count()) }}</span></span>
            </article>
        </div>

        <div class="list-filter-bar card admin-panel-card mb-3">
            <div class="flex-grow-1">
                <label class="form-label" for="report_employee_search">Tìm nhân viên</label>
                <input class="form-control" id="report_employee_search" type="search" maxlength="100" placeholder="Tên, mã nhân viên hoặc phòng ban" data-filter-control="search">
            </div>
        </div>

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-table"></i></span><span><strong>Chi tiết theo nhân viên</strong><small>Tháng {{ \Illuminate\Support\Carbon::createFromFormat('Y-m', $month)->format('m/Y') }}</small></span></div>
                <span class="admin-role-badge">{{ $rows->count() }} nhân viên</span>
            </div>
            <div class="table-responsive">
                <table class="table admin-table admin-report-table align-middle mb-0">
                    <thead><tr><th>Nhân viên</th><th>Mã</th><th>Phòng ban</th><th>Suất hiệu lực</th><th>Check-in</th><th>No-show</th><th>Đã hủy</th><th>Hủy sau chốt</th></tr></thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr data-filter-item>
                                <td><strong>{{ $row['name'] }}</strong></td>
                                <td>{{ $row['employee_id'] ?: '—' }}</td>
                                <td>{{ $row['department'] ?: '—' }}</td>
                                <td><span class="admin-report-number">{{ $row['registered'] }}</span></td>
                                <td><span class="admin-report-number admin-report-success">{{ $row['checked_in'] }}</span></td>
                                <td><span class="admin-report-number admin-report-danger">{{ $row['no_show'] }}</span></td>
                                <td><span class="admin-report-number">{{ $row['cancelled'] }}</span></td>
                                <td><span class="admin-report-number">{{ $row['cancelled_after_count'] }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="admin-empty-cell"><i class="bi bi-clipboard2-x"></i><span>Không có dữ liệu trong tháng này.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-report-footnote"><i class="bi bi-info-circle me-1"></i>Suất sau khi đã chốt vẫn được tính vào số suất bếp đã chuẩn bị và được tách riêng tại cột “Hủy sau chốt”.</div>
        </section>
    </div>
@endsection

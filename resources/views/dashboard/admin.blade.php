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
                <span>{{ \App\Support\VnDate::label(now()) }}</span>
            </div>
        </header>

        @if ($isOverview)
            <div class="admin-kpi-grid admin-kpi-grid--one-row mb-4">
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

            {{-- Chỉ hiện việc cần xử lý (chờ duyệt, chưa xử lý); thực đơn đã duyệt được ẩn khỏi tổng quan. --}}
            <section class="card admin-panel-card admin-action-panel" data-list-filter>
                <div class="card-header admin-panel-heading admin-panel-heading--always">
                    <div>
                        <span class="admin-panel-icon"><i class="bi bi-list-check"></i></span>
                        <span><strong>Việc cần xử lý</strong><small>Thực đơn và đề xuất điều chỉnh đang chờ duyệt, sắp xếp theo hạn xử lý</small></span>
                    </div>
                    <a class="btn btn-sm btn-primary" href="{{ route('admin.menu-approvals') }}">Mở Duyệt thực đơn</a>
                </div>
                @if ($pendingUsers > 0 || $pendingComplaints > 0)
                    <div class="admin-action-chips">
                        @if ($pendingUsers > 0)
                            <a class="admin-action-chip" href="{{ route('admin.users.index') }}"><i class="bi bi-person-check"></i>{{ $pendingUsers }} tài khoản chờ phân quyền</a>
                        @endif
                        @if ($pendingComplaints > 0)
                            <a class="admin-action-chip" href="{{ route('admin.complaints.index') }}"><i class="bi bi-chat-square-dots"></i>{{ $pendingComplaints }} phản hồi chưa xử lý{{ $overdueComplaints > 0 ? ' ('.$overdueComplaints.' quá hạn)' : '' }}</a>
                        @endif
                    </div>
                @endif
                <div class="table-responsive">
                    <table class="table admin-table align-middle mb-0">
                        <thead><tr><th>Loại việc</th><th>Ngày áp dụng</th><th>Nội dung</th><th>Người gửi</th><th>Hạn xử lý</th><th class="text-end">Thao tác</th></tr></thead>
                        <tbody>
                            @forelse ($actionItems as $item)
                                @php
                                    $deadline = $item['deadline'];
                                    $isOverdue = $deadline && now()->greaterThan($deadline);
                                    $isDueSoon = $deadline && ! $isOverdue && now()->diffInHours($deadline) <= 24;
                                @endphp
                                <tr data-filter-item>
                                    <td><span class="badge rounded-pill {{ $item['type'] === 'menu' ? 'text-bg-primary' : 'text-bg-warning' }}">{{ $item['type'] === 'menu' ? 'Thực đơn chờ duyệt' : 'Đề xuất điều chỉnh' }}</span></td>
                                    <td class="text-nowrap fw-semibold">{{ \App\Support\VnDate::label($item['serve_date']) }}</td>
                                    <td><div class="admin-menu-preview">{{ \Illuminate\Support\Str::limit(str_replace("\n", ' · ', $item['content']), 120) }}</div></td>
                                    <td>{{ $item['requester'] ?? '—' }}</td>
                                    <td class="text-nowrap">{{ $deadline?->format('H:i d/m/Y') ?? '—' }}
                                        @if ($isOverdue)<span class="badge text-bg-danger d-block mt-1">Đã quá hạn</span>@elseif ($isDueSoon)<span class="badge text-bg-warning d-block mt-1">Sắp hết hạn</span>@endif
                                    </td>
                                    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="{{ route('admin.menu-approvals', ['type' => $item['type']]) }}">Xử lý</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="admin-empty-cell"><i class="bi bi-check2-all"></i><span>Không có thực đơn hoặc đề xuất nào cần xử lý. Các thực đơn đã duyệt được ẩn khỏi tổng quan.</span></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection

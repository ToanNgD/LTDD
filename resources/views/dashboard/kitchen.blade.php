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
        $mealTypeLabels = ['lunch' => 'Bữa trưa'];
        $kitchenPageTitles = [
            'overview' => 'Tổng quan',
            'checkin' => 'Check-in suất ăn',
            'attendance' => 'Danh sách suất ăn',
            'menu' => 'Quản lý thực đơn',
            'recent-menus' => 'Thực đơn gần đây',
        ];

        $totalActive = max(0, (int) $mealStats['registered']);
        $checkedInCount = (int) $mealStats['checkedIn'];
        $checkinRate = $totalActive > 0 ? (int) round(($checkedInCount / $totalActive) * 100) : 0;
        $defaultShift = old('meal_type', 'lunch');
        $editMenu = $editMenu ?? null;
    @endphp

    <div class="portal-page portal-page--kitchen kitchen-dashboard" data-list-filter>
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
                    <span>{{ today()->translatedFormat('l, d/m/Y') }}</span>
                </span>
            </div>
        </header>

        @if ($screen === 'overview')
        @include('reports.partials.day-stats', ['stats' => $todayStats, 'title' => 'Suất ăn hôm nay'])
        @include('reports.partials.day-stats', ['stats' => $tomorrowStats, 'title' => 'Ngày mai', 'compact' => true])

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
                            </tbody>
                        </table>
                    </div>
                </section>
                @endif
            </div>

            <aside class="col-12 d-flex flex-column gap-4">
                @if ($screen === 'menu')
                <div class="menu-create-actions">
                    @if ($editMenu)
                        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#kitchen-menu-modal"><i class="bi bi-pencil-square me-2"></i>Sửa thực đơn</button>
                    @else
                        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#menu-batch-modal"><i class="bi bi-calendar2-plus me-2"></i>Lập thực đơn</button>
                        <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#menu-import-modal"><i class="bi bi-upload me-2"></i>Nhập từ tệp</button>
                    @endif
                    <a class="btn btn-outline-secondary ms-sm-auto" href="{{ route('kitchen.screens.show', 'recent-menus') }}">Danh sách thực đơn<i class="bi bi-arrow-right ms-2"></i></a>
                </div>
                @if (! $editMenu)
                    <div class="modal fade menu-batch-modal" id="menu-batch-modal" tabindex="-1" aria-labelledby="menu-batch-title" aria-hidden="true">
                        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-lg-down">
                            <div class="modal-content">
                                <div class="modal-header"><h2 class="modal-title fs-5" id="menu-batch-title">Lập thực đơn</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng biểu mẫu"></button></div>
                                <div class="modal-body">@include('menus.batch-form', ['inModal' => true])</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal fade" id="menu-import-modal" tabindex="-1" aria-labelledby="menu-import-title" aria-hidden="true">
                        <div class="modal-dialog modal-dialog-centered">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('kitchen.menus.import.preview') }}" enctype="multipart/form-data" data-menu-import>
                                    @csrf
                                    <div class="modal-header"><h2 class="modal-title fs-5" id="menu-import-title">Nhập thực đơn từ tệp</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng biểu mẫu"></button></div>
                                    <div class="modal-body p-4">
                                        <label for="menu-import-file" class="form-label">Tệp CSV hoặc Excel XLSX (tối đa 2 MB)</label>
                                        <div class="menu-import-picker">
                                            <input id="menu-import-file" type="file" name="file" accept=".csv,.xlsx" aria-label="Chọn tệp thực đơn CSV hoặc Excel XLSX" required>
                                            <div aria-hidden="true"><i class="bi bi-cloud-arrow-up"></i><strong data-import-filename>Chọn hoặc kéo thả tệp vào đây</strong></div>
                                        </div>
                                        <div class="menu-import-templates mt-4">
                                            <a href="{{ route('kitchen.menus.import.template') }}" class="btn btn-outline-secondary"><i class="bi bi-filetype-csv me-2"></i>Tải mẫu CSV</a>
                                            <a href="{{ route('kitchen.menus.import.template', ['format' => 'xlsx']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-2"></i>Tải mẫu Excel</a>
                                        </div>
                                    </div>
                                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-primary">Xem trước<i class="bi bi-arrow-right ms-2"></i></button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                @endif
                @if ($editMenu)
                <div class="modal fade" id="kitchen-menu-modal" tabindex="-1" aria-labelledby="kitchen-menu-title" aria-hidden="true">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <form method="POST" action="{{ $editMenu ? route('kitchen.menus.update', $editMenu->serve_date->toDateString()) : route('kitchen.menus.store') }}" id="kitchenMenuForm">
                            @csrf
                                @if ($editMenu) @method('PUT') @endif
                                <div class="modal-header">
                                    <h2 class="modal-title fs-5" id="kitchen-menu-title">{{ $editMenu ? 'Cập nhật thực đơn' : 'Tạo thực đơn' }}</h2>
                                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                </div>
                                <div class="modal-body row g-3">
                                    <div class="col-12">
                                        <label for="menu_date" class="form-label">Ngày áp dụng</label>
                                        @php($canChangeDate = $editMenu && $editMenu->first_submitted_at === null && $editMenu->submitted_at === null)
                                        <input id="menu_date" class="form-control" type="date" name="menu_date" min="{{ today()->toDateString() }}" value="{{ old('menu_date', $editMenu?->serve_date->toDateString() ?? today()->addDay()->toDateString()) }}" {{ $editMenu && ! $canChangeDate ? 'readonly' : '' }} required>
                                        <div class="form-text">{{ $canChangeDate ? 'Bản nháp chưa từng gửi duyệt được đổi sang ngày khác nếu ngày đó còn trước hạn chốt 17:00 thứ Bảy.' : 'Thực đơn đã từng gửi duyệt giữ nguyên ngày áp dụng và lịch sử gửi duyệt.' }}</div>
                                    </div>
                                    <div class="col-12">
                                        <label for="dishes" class="form-label">Thực đơn ca trưa</label>
                                        <textarea id="dishes" class="form-control" name="dishes" rows="4" placeholder="Nhập danh sách món ăn...">{{ old('dishes', $editMenu?->dishes) }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <label for="kitchen_notes" class="form-label">Ghi chú</label>
                                        <textarea id="kitchen_notes" class="form-control" name="kitchen_notes" rows="2" placeholder="Ghi chú tùy chọn...">{{ old('kitchen_notes', $editMenu?->note) }}</textarea>
                                    </div>
                                    <div class="col-12">
                                        <label for="estimated_cost" class="form-label">Chi phí dự kiến <span class="text-muted fw-normal">(tham khảo nội bộ, tùy chọn)</span></label>
                                        <input id="estimated_cost" class="form-control" type="number" name="estimated_cost" min="0" step="0.01" value="{{ old('estimated_cost', $editMenu?->estimated_cost) }}">
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                            <button class="btn btn-primary" style="background-color:#0f766e;border-color:#0f766e" type="submit"><i class="bi bi-save me-1"></i>{{ $editMenu ? 'Lưu chỉnh sửa' : 'Lưu bản nháp' }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endif

                @endif

                @if (in_array($screen, ['menu', 'recent-menus'], true))
                <section class="card portal-panel kitchen-menu-list" aria-label="Danh sách thực đơn">
                    <form method="GET" action="{{ route('kitchen.screens.show', $screen) }}" class="kitchen-menu-filters p-3 border-bottom">
                        <div><label class="form-label" for="menu_date_from">Từ ngày</label><input class="form-control" id="menu_date_from" type="date" name="date_from" value="{{ request('date_from') }}" max="{{ request('date_to') }}"></div>
                        <div><label class="form-label" for="menu_date_to">Đến ngày</label><input class="form-control" id="menu_date_to" type="date" name="date_to" value="{{ request('date_to') }}" min="{{ request('date_from') }}"></div>
                        <div><label class="form-label" for="menu_status">Trạng thái</label><select class="form-select" id="menu_status" name="status"><option value="">Tất cả trạng thái</option>@foreach ($menuStatusLabels as $status => $label)<option value="{{ $status }}" @selected(request('status') === $status)>{{ $label }}</option>@endforeach</select></div>
                        <div><label class="form-label" for="menu_sort">Sắp xếp</label><select class="form-select" id="menu_sort" name="sort">@foreach (['date_desc' => 'Ngày: mới đến cũ', 'date_asc' => 'Ngày: cũ đến mới', 'cost_asc' => 'Chi phí: thấp đến cao', 'cost_desc' => 'Chi phí: cao đến thấp'] as $value => $label)<option value="{{ $value }}" @selected(request('sort', 'date_desc') === $value)>{{ $label }}</option>@endforeach</select></div>
                        <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Lọc</button><a class="btn btn-outline-secondary" href="{{ route('kitchen.screens.show', $screen) }}">Đặt lại</a></div>
                    </form>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0 kitchen-menu-table">
                            <thead><tr><th scope="col">Ngày áp dụng</th><th scope="col">Món ăn / Ghi chú</th><th scope="col">Chi phí dự kiến</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
                            <tbody>
                            @forelse ($menus as $menu)
                                <tr>
                                    <td class="text-nowrap fw-semibold">{{ $menu->serve_date->format('d/m/Y') }}</td>
                                    <td>
                                        <div class="pre-line">{{ $menu->dishes ?: 'Chưa cập nhật món ăn' }}</div>
                                        @if ($menu->note)<div class="text-muted mt-1 pre-line">{{ $menu->note }}</div>@endif
                                        @if ($menu->reject_reason)<div class="text-danger mt-1 pre-line">Lý do không duyệt{{ $menu->status === 'draft' ? ' (lần trước)' : '' }}: {{ $menu->reject_reason }}</div>@endif
                                    </td>
                                    <td class="text-nowrap">{{ $menu->estimated_cost !== null ? number_format((float) $menu->estimated_cost, 0, ',', '.').' đ' : '—' }}</td>
                                    <td>
                                        <span class="badge rounded-pill {{ $menuStatusClasses[$menu->status] ?? 'text-bg-light' }}">{{ $menuStatusLabels[$menu->status] ?? $menu->status }}</span>
                                        @if ($menu->is_late_submit)<div class="mt-1"><span class="badge text-bg-warning">Gửi trễ hạn</span></div>@endif
                                        @if ($menu->is_late_approve)<div class="mt-1"><span class="badge text-bg-warning">Duyệt trễ hạn</span></div>@endif
                                        @if (in_array($menu->status, ['draft', 'pending', 'rejected'], true))
                                            <div class="small mt-1 text-muted">Hạn gửi: 17:00 {{ $menuService->submissionDeadline($menu->serve_date)->format('d/m') }} · Hạn chốt: 17:00 {{ $menuService->approvalDeadline($menu->serve_date)->format('d/m') }}</div>
                                        @endif
                                    </td>
                                    <td>
                                        <div class="d-flex gap-2 flex-wrap">
                                        @php($pastDeadline = $menuService->isPastHardDeadline($menu->serve_date))
                                        @if ($menu->status === 'draft' && ! $menu->serve_date->isBefore(today()))
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => $menu->serve_date->toDateString()]) }}">Sửa</a>
                                            @unless ($pastDeadline)
                                                <form method="POST" action="{{ route('kitchen.menus.submit', $menu->serve_date->toDateString()) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Gửi duyệt</button></form>
                                            @else
                                                <span class="small text-danger">Đã qua hạn chốt, không thể gửi duyệt</span>
                                            @endunless
                                        @elseif ($menu->status === 'rejected' && ! $pastDeadline)
                                            <a class="btn btn-sm btn-outline-secondary" href="{{ route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => $menu->serve_date->toDateString()]) }}">Sửa nội dung</a>
                                            <form method="POST" action="{{ route('kitchen.menus.submit', $menu->serve_date->toDateString()) }}">@csrf<button class="btn btn-sm btn-outline-primary" type="submit">Gửi duyệt lại</button></form>
                                        @elseif ($menu->status === 'rejected')
                                            <span class="text-muted small">Đã qua hạn chốt, không sửa bản bị từ chối</span>
                                        @elseif ($menu->status === 'approved')
                                            @php($changeBlock = $menuService->canRequestChange($menu))
                                            @php($pendingChange = $menu->changeRequests->firstWhere('status', 'pending'))
                                            @if ($pendingChange)
                                                <span class="small text-warning">Đề xuất điều chỉnh đang chờ duyệt (hạn xử lý {{ $pendingChange->expires_at?->format('H:i d/m') }})</span>
                                            @elseif ($changeBlock === null)
                                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#change-request-{{ $menu->id }}">Đề xuất điều chỉnh</button>
                                                <div class="modal fade" id="change-request-{{ $menu->id }}" tabindex="-1" aria-hidden="true">
                                                    <div class="modal-dialog modal-lg"><div class="modal-content">
                                                        <form method="POST" action="{{ route('kitchen.menus.change-requests.store', $menu) }}">
                                                            @csrf
                                                            <input type="hidden" name="original_dishes" value="{{ $menu->dishes }}">
                                                            <div class="modal-header"><h2 class="modal-title fs-5">Đề xuất điều chỉnh thực đơn {{ $menu->serve_date->format('d/m/Y') }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                                            <div class="modal-body row g-3">
                                                                <div class="col-md-6"><label class="form-label">Ngày áp dụng</label><input class="form-control" value="{{ $menu->serve_date->format('d/m/Y') }}" readonly></div>
                                                                <div class="col-md-6"><label class="form-label">Hạn gửi đề xuất</label><input class="form-control" value="{{ $menuService->changeRequestSubmitDeadline($menu->serve_date)->format('H:i d/m/Y') }}" readonly></div>
                                                                <div class="col-12"><label class="form-label">Danh sách món ăn hiện tại</label><textarea class="form-control" rows="3" readonly>{{ $menu->dishes }}</textarea></div>
                                                                <div class="col-12"><label class="form-label" for="proposed-{{ $menu->id }}">Danh sách món ăn đề xuất</label><textarea id="proposed-{{ $menu->id }}" class="form-control" name="proposed_dishes" rows="3" required>{{ $menu->dishes }}</textarea></div>
                                                                <div class="col-12"><label class="form-label" for="reason-{{ $menu->id }}">Lý do điều chỉnh</label><textarea id="reason-{{ $menu->id }}" class="form-control" name="reason" rows="2" required></textarea></div>
                                                                <div class="col-12"><label class="form-label" for="cr-note-{{ $menu->id }}">Ghi chú</label><textarea id="cr-note-{{ $menu->id }}" class="form-control" name="proposed_note" rows="2"></textarea></div>
                                                            </div>
                                                            <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary" type="submit">Gửi duyệt</button></div>
                                                        </form>
                                                    </div></div>
                                                </div>
                                            @else
                                                <span class="small text-muted">{{ $changeBlock }}</span>
                                            @endif
                                            @foreach ($menu->changeRequests->where('status', '!=', 'pending')->take(1) as $lastChange)
                                                <div class="small text-muted w-100">Đề xuất gần nhất: {{ $changeRequestStatusLabels[$lastChange->status] ?? $lastChange->status }}{{ $lastChange->review_note ? ' – '.$lastChange->review_note : '' }}</div>
                                            @endforeach
                                        @elseif (in_array($menu->status, ['draft'], true))
                                            <span class="text-muted small">Đã qua ngày áp dụng</span>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-muted py-5">Không có thực đơn phù hợp.</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="kitchen-menu-pagination border-top p-3">
                        <span class="text-muted">{{ $menus->total() }} thực đơn</span>
                        {{ $menus->onEachSide(1)->links('pagination::bootstrap-5') }}
                    </div>
                </section>
                @endif

            </aside>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(() => {
    const filterButtons = document.querySelectorAll('[data-attendance-filter]');
    const searchInput = document.getElementById('attendanceSearch');
    const rows = document.querySelectorAll('[data-attendance-row]');
    const visibleBadge = document.getElementById('attendanceVisibleBadge');
    const initialStatus = @json(request()->query('status', 'all'));
    let activeFilter = initialStatus === 'all' ? 'all' : `status:${initialStatus}`;

    const applyAttendanceFilter = () => {
        const normalizeSearchText = (value) => String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/đ/gi, 'd').toLocaleLowerCase('vi').trim();
        const query = normalizeSearchText(searchInput?.value);
        let visibleCount = 0;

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
            if (show) visibleCount++;
        });

        if (visibleBadge) {
            visibleBadge.textContent = `${visibleCount} suất`;
        }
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

    const menuModal = document.getElementById('kitchen-menu-modal');
    if (menuModal && @json(isset($editMenu) && $editMenu !== null)) {
        bootstrap.Modal.getOrCreateInstance(menuModal).show();
    }

})();
</script>
@endpush

@if ($screen === 'checkin')
    @push('scripts')
        @vite('resources/js/qr.js')
    @endpush
@endif

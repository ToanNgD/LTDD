@extends('layouts.app')

@section('title', 'Bếp | QLBA CPC1')

@section('content')
    @php
        $mealStatusLabels = [
            'registered' => 'Chờ check-in',
            'checked_in' => 'Đã check-in',
            'no_show' => 'Vắng mặt',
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
        <div class="portal-kpi-grid mb-3" aria-label="Thống kê suất ăn hôm nay">
            @foreach ([
                ['label' => 'Đăng ký hôm nay', 'value' => $mealStats['registered'], 'icon' => 'bi-people-fill', 'color' => 'teal'],
                ['label' => 'Đã check-in', 'value' => $mealStats['checkedIn'], 'icon' => 'bi-person-check-fill', 'color' => 'green'],
                ['label' => 'Chờ check-in', 'value' => $mealStats['pending'], 'icon' => 'bi-hourglass-split', 'color' => 'amber'],
                ['label' => 'Vắng mặt (no-show)', 'value' => $mealStats['noShow'], 'icon' => 'bi-person-x-fill', 'color' => 'red'],
            ] as $stat)
                <article class="portal-kpi-card portal-kpi-{{ $stat['color'] }}">
                    <span class="portal-kpi-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                    <span class="portal-kpi-copy">
                        <span class="portal-kpi-label">{{ $stat['label'] }}</span>
                        <span class="portal-kpi-value">{{ number_format($stat['value']) }}</span>
                    </span>
                </article>
            @endforeach
        </div>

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
                <section class="card portal-panel" data-qr-scanner><div class="card-body">
                    <h2 class="h5 mb-3">Check-in bằng mã QR</h2>
                    <p class="text-muted small">Bật camera để quét QR nhân viên xuất trình. Chỉ phát suất sau khi hệ thống xác nhận thành công.</p>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <button class="btn btn-primary" type="button" data-camera-start>Bật camera</button>
                        <button class="btn btn-outline-secondary" type="button" data-camera-stop disabled>Tắt camera</button>
                        <button class="btn btn-outline-primary" type="button" data-camera-next disabled>Quét tiếp</button>
                    </div>
                    <label class="form-label" for="qr-camera">Camera</label>
                    <select id="qr-camera" class="form-select mb-3" data-camera-select disabled><option value="">Camera mặc định</option></select>
                    <div id="meal-qr-reader" class="meal-qr-reader" aria-label="Khung quét mã QR"></div>
                    <div class="scan-status mt-3" data-scan-result role="status" aria-live="polite">Camera chưa bật. Bạn cũng có thể nhập mã hoặc dùng máy quét ngoài.</div>
                    <form method="POST" action="{{ route('kitchen.checkins.store') }}" class="row g-3 align-items-end" data-qr-checkin-form>
                        @csrf
                        <input type="hidden" name="method" value="qr">
                        <div class="col-md-9"><label class="form-label" for="qr_token">Mã từ máy quét</label><input id="qr_token" name="qr_token" class="form-control" maxlength="100" required autocomplete="off" placeholder="Quét hoặc nhập mã suất ăn"></div>
                        <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Xác nhận nhận suất</button></div>
                    </form>
                </div></section>
                <section class="card portal-panel kitchen-checkin-card" id="manual-checkin">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-upc-scan"></i></span>
                            <span>
                                <strong>Check-in thủ công</strong>
                                <small>Check-in ca trưa trong khung giờ phát suất.</small>
                            </span>
                        </div>
                        <button class="btn btn-success" type="button" data-bs-toggle="modal" data-bs-target="#manual-checkin-modal">
                            <i class="bi bi-upc-scan me-1"></i>Check-in thủ công
                        </button>
                    </div>
                    <div class="card-body">Mở biểu mẫu để ghi nhận check-in cho nhân viên.</div>
                </section>
                <div class="modal fade" id="manual-checkin-modal" tabindex="-1" aria-labelledby="manual-checkin-title" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST" action="{{ route('kitchen.checkins.store') }}" class="row g-3 align-items-end">
                            @csrf
                                <input type="hidden" name="method" value="manual">
                                <div class="modal-header">
                                    <h2 class="modal-title fs-5" id="manual-checkin-title">Check-in thủ công</h2>
                                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label for="employee_code" class="form-label">Mã nhân viên</label>
                                        <input id="employee_code" class="form-control form-control-lg" name="employee_code" value="{{ old('employee_code', request()->query('employee_code')) }}" placeholder="VD: NV-001" autocomplete="off" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="checkin_reason" class="form-label">Lý do check-in thủ công</label>
                                        <textarea id="checkin_reason" class="form-control" name="reason" maxlength="1000" required placeholder="Ví dụ: thiết bị hết pin, lỗi máy quét">{{ old('reason') }}</textarea>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                    <button class="btn btn-success" type="submit"><i class="bi bi-check2-circle me-1"></i>Ghi nhận check-in</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endif

                @if ($screen === 'attendance')
                <p class="small text-muted mb-0">No-show được hệ thống cập nhật tự động sau {{ $noShowCutoff->format('H:i') }} đối với suất chưa nhận. Không cần đánh dấu thủ công. Chỉ xác nhận nhận muộn khi đã đối chiếu việc giao suất thực tế.</p>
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
                            <button type="button" class="kitchen-filter-pill" data-attendance-filter="status:no_show">Vắng mặt</button>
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
                                                <form method="POST" action="{{ route('kitchen.checkins.undo', $meal) }}" onsubmit="return confirm('Hoàn tác check-in của nhân viên này?')">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-arrow-counterclockwise me-1"></i>Hoàn tác</button>
                                                </form>
                                            @elseif ($meal->status === 'registered' && $empCode !== '')
                                                <a class="btn btn-sm btn-outline-success" href="{{ route('kitchen.screens.show', ['screen' => 'checkin', 'employee_code' => $empCode]) }}">
                                                    <i class="bi bi-box-arrow-in-up me-1"></i>Điền mã
                                                </a>
                                            @elseif ($meal->status === 'no_show' && $meal->user?->status === 'active')
                                                <details class="text-start no-show-reconciliation">
                                                    <summary class="text-primary">Xác nhận nhận suất muộn</summary>
                                                    <form method="POST" action="{{ route('kitchen.checkins.override-no-show', $meal) }}" class="mt-2">
                                                        @csrf
                                                        <label for="late-reason-{{ $meal->id }}" class="form-label">Lý do xác nhận</label>
                                                        <textarea id="late-reason-{{ $meal->id }}" class="form-control mb-2" name="reason" maxlength="1000" rows="2" required placeholder="Nêu lý do và căn cứ xác minh">{{ old('reason') }}</textarea>
                                                        <div class="form-check mb-2">
                                                            <input id="late-confirm-{{ $meal->id }}" type="checkbox" class="form-check-input" name="confirmed_received" value="1" required>
                                                            <label for="late-confirm-{{ $meal->id }}" class="form-check-label small">Đã xác minh nhân viên thực sự nhận suất; không cấp thêm suất.</label>
                                                        </div>
                                                        <button type="submit" class="btn btn-sm btn-outline-primary">Xác nhận và lưu lịch sử</button>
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
                                        <input id="menu_date" class="form-control" type="date" name="menu_date" min="{{ today()->toDateString() }}" value="{{ old('menu_date', $editMenu?->serve_date->toDateString() ?? today()->addDay()->toDateString()) }}" {{ $editMenu ? 'readonly' : '' }} required>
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
                                        <label for="estimated_cost" class="form-label">Chi phí dự kiến</label>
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

                @if ($screen === 'recent-menus')
                <section class="card portal-panel" id="recent-kitchen-menus">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-journals"></i></span>
                            <span>
                                <strong>Thực đơn gần đây</strong>
                                <small>Theo dõi trạng thái duyệt, lý do từ chối và gửi duyệt</small>
                            </span>
                        </div>
                        <span class="badge rounded-pill text-bg-light border">{{ $menus->count() }} ngày</span>
                    </div>
                    <div class="list-group list-group-flush">
                        <div class="list-filter-bar">
                            <div class="flex-grow-1">
                                <label class="form-label" for="kitchen_menu_search">Tìm thực đơn</label>
                                <input class="form-control" id="kitchen_menu_search" type="search" maxlength="100" placeholder="Món ăn hoặc ghi chú" data-filter-control="search">
                            </div>
                            <div>
                                <label class="form-label" for="kitchen_menu_status">Trạng thái</label>
                                <select class="form-select" id="kitchen_menu_status" data-filter-control="status">
                                    <option value="all">Tất cả trạng thái</option>
                                    @foreach ($menuStatusLabels as $status => $label)
                                        <option value="{{ $status }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @forelse ($menus as $menu)
                            <article class="list-group-item kitchen-menu-card-item" data-filter-item data-filter-status="{{ $menu->status }}">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-2">
                                    <div class="fw-bold">
                                        <i class="bi bi-calendar-event me-1 text-success"></i>{{ $menu->serve_date->format('d/m/Y') }}
                                    </div>
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        @if ($menu->is_late_submit)<span class="badge text-bg-warning">Gửi trễ hạn</span>@endif
                                        @if ($menu->is_late_approve)<span class="badge text-bg-warning">Duyệt trễ hạn</span>@endif
                                        @if ($menu->status === 'pending' && $menu->approval_deadline?->isPast())<span class="badge text-bg-warning">Quá hạn duyệt mềm</span>@endif
                                        @if ($menu->status === 'expired')
                                            <span class="badge text-bg-danger">Quá hạn duyệt</span>
                                        @endif
                                        <span class="badge rounded-pill {{ $menuStatusClasses[$menu->status] ?? 'text-bg-light' }}">
                                            {{ $menuStatusLabels[$menu->status] ?? $menu->status }}
                                        </span>
                                    </div>
                                </div>

                                <div class="small text-muted d-flex flex-column gap-1">
                                    <div><strong class="text-dark">Ca trưa:</strong> {{ $menu->dishes ?: 'Chưa cập nhật' }}</div>
                                    @if ($menu->note)
                                        <div><strong class="text-dark">Ghi chú:</strong> {{ $menu->note }}</div>
                                    @endif
                                    @if ($menu->status === 'pending')
                                        <div><strong class="text-dark">Hạn duyệt:</strong> {{ $menu->approval_deadline?->format('d/m/Y H:i') ?: '—' }}</div>
                                    @endif
                                </div>

                                @if ($menu->reject_reason)
                                    <div class="kitchen-menu-feedback kitchen-menu-feedback--rejected">
                                        <strong><i class="bi bi-exclamation-triangle me-1"></i>Lý do không duyệt:</strong> {{ $menu->reject_reason }}
                                    </div>
                                @endif

                                <div class="d-flex flex-wrap gap-2 mt-3">
                                    @if (in_array($menu->status, ['draft', 'rejected'], true))
                                        <a
                                            class="btn btn-sm btn-outline-secondary"
                                            href="{{ route('kitchen.screens.show', ['screen' => 'menu', 'edit_date' => $menu->serve_date->toDateString()]) }}"
                                        >
                                            <i class="bi bi-pencil-square me-1"></i>Nạp để sửa
                                        </a>
                                    @endif
                                    @if (in_array($menu->status, ['draft', 'rejected'], true) && ! $menu->serve_date->isBefore(today()))
                                        <form method="POST" action="{{ route('kitchen.menus.submit', $menu->serve_date->toDateString()) }}">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi duyệt</button>
                                        </form>
                                    @elseif (in_array($menu->status, ['draft', 'rejected'], true))
                                        <span class="small text-danger fw-semibold">Ngày áp dụng đã qua.</span>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="list-group-item">
                                <div class="portal-empty-state py-3">
                                    <i class="bi bi-journal-x"></i>
                                    <span>Chưa có thực đơn nào.</span>
                                </div>
                            </div>
                        @endforelse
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

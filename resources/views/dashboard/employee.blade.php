@extends('layouts.app')

@section('title', 'Nhân viên | QLBA CPC1')

@section('content')
    @php
        $user = auth()->user();
        $displayName = $user->full_name ?: $user->email;
        $employeeCode = $user->employee_code ?: 'Chưa cập nhật mã NV';
        $cutoffTime = $registrationCutoff;
        $regDays = (int) config('qlba.meal_registration_days', 7);
        $employeePageTitles = [
            'overview' => 'Tổng quan',
            'menu' => 'Thực đơn & đăng ký suất ăn',
            'complaints' => 'Góp ý / khiếu nại',
            'notices' => 'Thông báo bảng tin',
            'transfers' => 'Nhượng suất & chờ',
        ];
        $isPastTodayCutoff = now()->greaterThan(today()->setTimeFromTimeString($cutoffTime));
        $defaultRegDate = $isPastTodayCutoff ? today()->addDay()->toDateString() : today()->toDateString();
        $maxRegDate = today()->addDays($regDays)->toDateString();

        $weekStart = today()->startOfWeek();
        $weekDays = collect();
        foreach (range(0, 6) as $offset) {
            $date = $weekStart->copy()->addDays($offset);
            $weekDays->push([
                'date' => $date,
                'weekday' => $date->dayOfWeekIso === 7 ? 'CN' : 'T'.($date->dayOfWeekIso + 1),
                'meals' => $meals->filter(fn ($meal) => $meal->serve_date->isSameDay($date))
                    ->merge($mealHistory->filter(fn ($meal) => $meal->serve_date->isSameDay($date))),
            ]);
        }

        $mealTypeLabels = [
            'lunch' => 'Bữa trưa',
        ];
        $mealStatusLabels = [
            'registered' => 'Đã đăng ký',
            'checked_in' => 'Đã check-in',
            'no_show' => 'Vắng mặt',
            'cancelled' => 'Đã hủy',
        ];
        $mealStatusClasses = [
            'registered' => 'text-bg-primary',
            'checked_in' => 'text-bg-success',
            'no_show' => 'text-bg-danger',
            'cancelled' => 'text-bg-secondary',
        ];
        $menuStatusLabels = [
            'draft' => 'Bản nháp',
            'pending' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Cần chỉnh sửa',
        ];
        $menuStatusClasses = [
            'draft' => 'text-bg-secondary',
            'pending' => 'text-bg-warning',
            'approved' => 'text-bg-success',
            'rejected' => 'text-bg-danger',
        ];
        $complaintStatusLabels = [
            'pending' => 'Chờ bộ phận bếp xử lý',
            'escalated_admin' => 'Chuyển Admin xử lý',
            'resolved' => 'Đã giải quyết',
        ];
        $complaintStatusClasses = [
            'pending' => 'text-bg-warning',
            'escalated_admin' => 'text-bg-danger',
            'resolved' => 'text-bg-success',
        ];
    @endphp

    <div class="portal-page employee-dashboard" data-list-filter>
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    @if ($user->avatar_path)
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($user->avatar_path) }}" alt="{{ $displayName }}">
                    @else
                        <i class="bi bi-person-fill"></i>
                    @endif
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-cup-hot me-1"></i>Cổng thông tin nhân viên</span>
                    <h1 class="portal-title">{{ $employeePageTitles[$screen] ?? 'Cổng nhân viên' }}</h1>
                    <div class="portal-meta-chips">
                        <span><i class="bi bi-person-badge"></i>{{ $employeeCode }}</span>
                        <span><i class="bi bi-envelope"></i>{{ $user->email }}</span>
                        @if ($user->department?->name)
                            <span><i class="bi bi-building"></i>{{ $user->department->name }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="portal-header-actions">
                <div class="portal-status-pill {{ $isPastTodayCutoff ? 'portal-status-pill--warn' : 'portal-status-pill--ok' }}">
                    <i class="bi {{ $isPastTodayCutoff ? 'bi-alarm' : 'bi-clock-history' }}"></i>
                    <span>
                        @if ($isPastTodayCutoff)
                            Đã qua hạn {{ $cutoffTime }} hôm nay · Đặt từ ngày mai
                        @else
                            Mở đăng ký hôm nay đến {{ $cutoffTime }}
                        @endif
                    </span>
                </div>
            </div>
        </header>

        @if ($screen === 'overview')
        <div class="portal-kpi-grid mb-4" aria-label="Thống kê suất ăn tháng {{ now()->format('m/Y') }}">
            @foreach ([
                ['label' => 'Đăng ký tháng '.now()->format('m/Y'), 'value' => $monthlyStats['registered'], 'icon' => 'bi-calendar2-check', 'color' => 'blue'],
                ['label' => 'Đã check-in', 'value' => $monthlyStats['checkedIn'], 'icon' => 'bi-check2-circle', 'color' => 'green'],
                ['label' => 'Vắng mặt (no-show)', 'value' => $monthlyStats['noShow'], 'icon' => 'bi-calendar-x', 'color' => 'red'],
                ['label' => 'Đã hủy suất', 'value' => $monthlyStats['cancelled'], 'icon' => 'bi-x-circle', 'color' => 'slate'],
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

        <section class="employee-week-strip mb-4" aria-label="Tình trạng đăng ký trong tuần">
            <div class="employee-week-strip-heading">
                <strong><i class="bi bi-calendar-week me-2 text-primary"></i>Lịch suất ăn tuần này</strong>
                <span class="small text-muted">{{ $weekStart->format('d/m') }} – {{ $weekStart->copy()->addDays(6)->format('d/m/Y') }}</span>
            </div>
            <div class="employee-week-days">
                @foreach ($weekDays as $weekDay)
                    @php
                        $date = $weekDay['date'];
                        $dayMeals = $weekDay['meals'];
                        $activeMeal = $dayMeals->first(fn ($meal) => in_array($meal->status, ['registered', 'checked_in'], true));
                        $hasCheckedIn = $dayMeals->contains(fn ($meal) => $meal->status === 'checked_in');
                        $hasNoShow = $dayMeals->contains(fn ($meal) => $meal->status === 'no_show');
                        $hasCancelledMeal = $dayMeals->contains(fn ($meal) => $meal->status === 'cancelled');

                        if ($hasCheckedIn) {
                            $dayStatus = 'Đã check-in';
                            $statusBadgeClass = 'employee-week-status--checked';
                        } elseif ($activeMeal) {
                            $dayStatus = $mealTypeLabels[$activeMeal->meal_type] ?? 'Đã đăng ký';
                            $statusBadgeClass = 'employee-week-status--active';
                        } elseif ($hasNoShow) {
                            $dayStatus = 'Vắng mặt';
                            $statusBadgeClass = 'employee-week-status--noshow';
                        } elseif ($hasCancelledMeal) {
                            $dayStatus = 'Đã hủy';
                            $statusBadgeClass = 'employee-week-status--cancelled';
                        } elseif ($date->lt(today())) {
                            $dayStatus = 'Đã qua';
                            $statusBadgeClass = 'employee-week-status--idle';
                        } else {
                            $dayStatus = 'Chưa đặt';
                            $statusBadgeClass = 'employee-week-status--idle';
                        }

                    @endphp
                    <div class="employee-week-day {{ $date->isToday() ? 'is-today' : '' }}">
                        <span class="employee-week-label">{{ $weekDay['weekday'] }}</span>
                        <strong class="employee-week-num">{{ $date->format('d') }}</strong>
                        <span class="employee-week-status {{ $statusBadgeClass }}">{{ $dayStatus }}</span>
                    </div>
                @endforeach
            </div>
        </section>
        @endif

        <div class="row g-4 align-items-start">
            <div class="col-12 d-flex flex-column gap-4">
                @if ($screen === 'menu')
                <section class="card portal-panel" id="meal-menu">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-journal-richtext"></i></span>
                            <span>
                                <strong>Lịch thực đơn</strong>
                                <small>{{ $menuRangeStart->format('d/m/Y') }} – {{ $menuRangeEnd->format('d/m/Y') }} · Chọn ngày riêng hoặc xem cả tuần</small>
                            </span>
                        </div>
                        @if ($menus->isNotEmpty())
                            <span class="badge rounded-pill text-bg-primary">{{ $menus->count() }} ngày có thực đơn</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3 menu-calendar-controls">
                            <form method="GET" action="{{ route('employee.screens.show', 'menu') }}" class="d-flex flex-wrap align-items-end gap-2">
                                <div><label class="form-label small mb-1" for="menu_selected_date">Xem một ngày</label><input class="form-control form-control-sm" id="menu_selected_date" type="date" name="date" value="{{ request()->query('date') }}" required></div>
                                <button class="btn btn-sm btn-outline-primary" type="submit">Xem ngày</button>
                            </form>
                            <div class="d-flex gap-2">
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('employee.screens.show', ['screen' => 'menu', 'week' => $menuRangeStart->copy()->subWeek()->toDateString()]) }}"><i class="bi bi-chevron-left me-1"></i>Tuần trước</a>
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.screens.show', ['screen' => 'menu', 'week' => today()->toDateString()]) }}">Tuần hiện tại</a>
                                <a class="btn btn-sm btn-outline-secondary" href="{{ route('employee.screens.show', ['screen' => 'menu', 'week' => $menuRangeStart->copy()->addWeek()->toDateString()]) }}">Tuần sau<i class="bi bi-chevron-right ms-1"></i></a>
                            </div>
                        </div>
                        @if ($menus->isNotEmpty())
                            <div class="menu-day-tabs" role="tablist" aria-label="Chọn ngày xem thực đơn">
                                @foreach ($menus as $menu)
                                    @php
                                        $menuDate = $menu->serve_date;
                                        $weekdayShort = $menuDate->dayOfWeekIso === 7 ? 'CN' : 'T'.($menuDate->dayOfWeekIso + 1);
                                    @endphp
                                    <button
                                        type="button"
                                        class="menu-day-tab {{ $loop->first ? 'active' : '' }}"
                                        data-menu-tab="{{ $menuDate->toDateString() }}"
                                        role="tab"
                                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                    >
                                        <span>{{ $menuDate->isToday() ? 'Hôm nay' : $weekdayShort }}</span>
                                        <strong>{{ $menuDate->format('d/m') }}</strong>
                                    </button>
                                @endforeach
                            </div>

                            @foreach ($menus as $menu)
                                @php
                                    $menuDate = $menu->serve_date;
                                    $dateStr = $menuDate->toDateString();
                                    $existingMeal = $meals->first(fn ($meal) => $meal->serve_date->toDateString() === $dateStr);
                                    $canRegister = $dateStr <= $maxRegDate && now()->lte($menuDate->copy()->setTimeFromTimeString($cutoffTime));
                                @endphp
                                <div class="menu-day-panel {{ $loop->first ? '' : 'd-none' }}" data-menu-panel="{{ $dateStr }}">
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-bold">{{ $menuDate->translatedFormat('l, d/m/Y') }}</span>
                                            <span class="badge {{ $menuStatusClasses[$menu->status] ?? 'text-bg-secondary' }}">
                                                {{ $menuStatusLabels[$menu->status] ?? $menu->status }}
                                            </span>
                                        </div>
                                        @if ($existingMeal)
                                            <a class="btn btn-sm btn-outline-success" href="#upcoming-meals">{{ $existingMeal->status === 'checked_in' ? 'Đã check-in' : 'Đã đăng ký · Xem suất ăn' }}</a>
                                        @elseif ($canRegister)
                                            <form method="POST" action="{{ route('employee.meals.store') }}">
                                                @csrf
                                                <input type="hidden" name="meal_date" value="{{ $dateStr }}">
                                                <input type="hidden" name="meal_type" value="lunch">
                                                <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-calendar-plus me-1"></i>Đăng ký ngày này</button>
                                            </form>
                                        @else
                                            <span class="text-muted small">{{ $dateStr > $maxRegDate ? 'Chưa mở đăng ký' : 'Đã hết hạn đăng ký' }}</span>
                                        @endif
                                    </div>

                                    <div class="row g-3">
                                        <div class="col-12">
                                            <div class="employee-menu-item h-100">
                                                <div class="employee-menu-item-head">
                                                    <span class="employee-menu-item-label"><i class="bi bi-sun"></i>Ca trưa</span>
                                                </div>
                                                <div class="employee-menu-item-name">{{ $menu->dishes ?: 'Chưa cập nhật món' }}</div>
                                            </div>
                                        </div>
                                    </div>

                                    @if ($menu->note)
                                        <div class="mt-3 p-2 px-3 rounded-3 bg-light border small text-secondary">
                                            <i class="bi bi-chat-dots me-1 text-primary"></i><strong>Ghi chú:</strong> {{ $menu->note }}
                                        </div>
                                    @endif
                                </div>
                            @endforeach
                        @else
                            <div class="portal-empty-state">
                                <i class="bi bi-calendar2-week"></i>
                                <strong>Chưa có thực đơn sắp tới</strong>
                                <span class="small">Thực đơn mới từ bộ phận bếp sẽ hiển thị tại đây.</span>
                            </div>
                        @endif
                    </div>
                </section>
                @endif

                @if ($screen === 'complaints')
                <section class="card portal-panel" id="employee-complaints">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-chat-left-text"></i></span>
                            <span>
                                <strong>Góp ý / khiếu nại suất ăn</strong>
                                <small>Chỉ gửi được cho ngày ăn đã check-in (trong vòng 3 ngày gần nhất)</small>
                            </span>
                        </div>
                        <span class="badge rounded-pill text-bg-light border">{{ $complaints->count() }} gần đây</span>
                        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#employee-complaint-modal">
                            <i class="bi bi-plus-lg me-1"></i>Gửi góp ý
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="list-filter-bar mb-3 px-0">
                            <div class="flex-grow-1">
                                <label class="form-label" for="employee_complaint_search">Tìm góp ý</label>
                                <input class="form-control" id="employee_complaint_search" type="search" maxlength="100" placeholder="Nội dung hoặc loại góp ý" data-filter-control="search">
                            </div>
                            <div>
                                <label class="form-label" for="employee_complaint_status">Trạng thái</label>
                                <select class="form-select" id="employee_complaint_status" data-filter-control="status">
                                    <option value="all">Tất cả trạng thái</option>
                                    @foreach ($complaintStatusLabels as $status => $label)
                                        <option value="{{ $status }}">{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        @forelse ($complaints as $complaint)
                            <article class="employee-notice-item" data-filter-item data-filter-status="{{ $complaint->status }}">
                                <div class="d-flex justify-content-between align-items-start gap-3">
                                    <div>
                                        <span class="badge text-bg-light border me-1">{{ $complaint->category }}</span>
                                        <span class="small text-muted">
                                            Ngày ăn: {{ $complaint->mealRegistration?->serve_date?->format('d/m/Y') ?: '—' }} · Gửi: {{ optional($complaint->created_at)->format('d/m/Y') }}
                                        </span>
                                    </div>
                                    <span class="badge rounded-pill {{ $complaintStatusClasses[$complaint->status] ?? 'text-bg-secondary' }}">
                                        {{ $complaintStatusLabels[$complaint->status] ?? $complaint->status }}
                                    </span>
                                </div>
                                <div class="fw-medium mt-2">{{ $complaint->content }}</div>

                                @if ($complaint->image_path)
                                    <div class="employee-evidence-thumbs">
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" alt="Ảnh minh chứng" loading="lazy">
                                        </a>
                                    </div>
                                @endif

                                @if ($complaint->reply_content)
                                    <div class="complaint-reply-box">
                                        <strong>Phản hồi bộ phận phụ trách:</strong> {{ $complaint->reply_content }}
                                    </div>
                                @endif
                            </article>
                        @empty
                            <div class="portal-empty-state py-3">
                                <i class="bi bi-chat-square-heart"></i>
                                <span>Bạn chưa gửi góp ý nào.</span>
                            </div>
                        @endforelse
                    </div>
                    <div class="modal fade" id="employee-complaint-modal" tabindex="-1" aria-labelledby="employee-complaint-title" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('employee.complaints.store') }}" enctype="multipart/form-data">
                                    @csrf
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5" id="employee-complaint-title">Gửi góp ý / khiếu nại</h2>
                                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                    </div>
                                    <div class="modal-body row g-3">
                                        <div class="col-md-5">
                                            <label for="complaint_date" class="form-label">Ngày ăn liên quan</label>
                                            <select id="complaint_date" name="meal_registration_id" class="form-select" required>
                                                <option value="">Chọn suất đã nhận</option>
                                                @foreach ($feedbackEligibleMeals as $eligibleMeal)
                                                    <option value="{{ $eligibleMeal->id }}" @selected((string) old('meal_registration_id') === (string) $eligibleMeal->id)>{{ $eligibleMeal->serve_date->format('d/m/Y') }} · Ca trưa</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-7">
                                            <label for="complaint_type" class="form-label">Loại góp ý / khiếu nại</label>
                                            <select id="complaint_type" name="category" class="form-select" required>
                                                @foreach (['Chất lượng món ăn', 'Khẩu phần', 'Vệ sinh', 'Thái độ phục vụ', 'Khác'] as $category)
                                                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label for="complaint_content" class="form-label">Nội dung gửi đến bộ phận phụ trách</label>
                                            <textarea id="complaint_content" name="content" class="form-control" rows="3" placeholder="Mô tả cụ thể vấn đề hoặc đề xuất cải thiện..." required>{{ old('content') }}</textarea>
                                        </div>
                                        <div class="col-12">
                                            <label for="evidence_images" class="form-label">Ảnh minh chứng <span class="text-muted fw-normal">(JPG, PNG, WEBP · tối đa 5 ảnh)</span></label>
                                            <input id="evidence_images" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp">
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi góp ý</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </section>
                @endif
            </div>

            <aside class="col-12 d-flex flex-column gap-4">
                @if ($screen === 'menu')
                <section class="card portal-panel mb-4" id="upcoming-meals" data-list-filter>
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-calendar2-check"></i></span>
                            <span>
                                <strong>Suất ăn sắp tới</strong>
                                <small>Theo dõi và hủy suất chưa sử dụng</small>
                            </span>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#meal-registration-modal">
                                <i class="bi bi-plus-lg me-1"></i>Đăng ký suất ăn
                            </button>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.meals.history') }}">
                                <i class="bi bi-clock-history me-1"></i>Nhật ký suất ăn
                            </a>
                        </div>
                    </div>
                    <div class="list-filter-bar">
                        <div>
                            <label class="form-label" for="employee_meal_from">Từ ngày</label>
                            <input class="form-control" id="employee_meal_from" type="date" data-filter-control="date_from">
                        </div>
                        <div>
                            <label class="form-label" for="employee_meal_to">Đến ngày</label>
                            <input class="form-control" id="employee_meal_to" type="date" data-filter-control="date_to">
                        </div>
                        <div>
                            <label class="form-label" for="employee_meal_status">Trạng thái</label>
                            <select class="form-select" id="employee_meal_status" data-filter-control="status">
                                <option value="all">Tất cả trạng thái</option>
                                <option value="registered">Đã đăng ký</option>
                                <option value="checked_in">Đã check-in</option>
                            </select>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table portal-table align-middle mb-0">
                            <thead><tr><th>Ngày ăn</th><th>Ca ăn</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                            <tbody>
                                @forelse ($meals as $meal)
                                    <tr data-filter-item data-filter-date="{{ $meal->serve_date->toDateString() }}" data-filter-status="{{ $meal->status }}">
                                        <td class="fw-semibold">{{ $meal->serve_date->format('d/m/Y') }}</td>
                                        <td>{{ $mealTypeLabels[$meal->shift] ?? $meal->shift }}</td>
                                        <td><span class="badge rounded-pill {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $mealStatusLabels[$meal->status] ?? $meal->status }}</span></td>
                                        <td class="text-end">
                                            @if ($meal->status === 'registered')
                                                <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#meal-code-{{ $meal->id }}" aria-expanded="false" aria-controls="meal-code-{{ $meal->id }}">Xem QR nhận suất</button>
                                                <div id="meal-code-{{ $meal->id }}" class="collapse mt-2 text-center" data-meal-qr data-token="{{ $meal->qr_token }}">
                                                    <canvas class="meal-qr-canvas" role="img" aria-label="Mã QR nhận suất ngày {{ $meal->serve_date->format('d/m/Y') }}"></canvas>
                                                    <p class="small text-muted mb-1" data-qr-message role="status">Mở QR để xuất trình tại bếp. Chỉ có hiệu lực khi suất chưa được nhận.</p>
                                                    <code class="d-block text-break">{{ $meal->qr_token }}</code>
                                                </div>
                                            @endif
                                            @if ($meal->status === 'registered' && now()->lt($meal->serve_date->copy()->startOfDay()))
                                                <form method="POST" action="{{ route('employee.meals.cancel') }}" class="d-inline-flex" onsubmit="return confirm('Bạn có chắc muốn hủy suất ăn này?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="meal_date" value="{{ $meal->serve_date->toDateString() }}">
                                                    <input type="hidden" name="meal_type" value="{{ $meal->shift }}">
                                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-x-lg me-1"></i>Hủy suất</button>
                                                </form>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4"><div class="portal-empty-state"><i class="bi bi-calendar-plus"></i><span>Bạn chưa đăng ký suất ăn sắp tới.</span></div></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
                <div class="modal fade" id="meal-registration-modal" tabindex="-1" aria-labelledby="meal-registration-title" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <form method="POST" action="{{ route('employee.meals.store') }}">
                                @csrf
                                <div class="modal-header">
                                    <h2 class="modal-title fs-5" id="meal-registration-title">Đăng ký suất ăn</h2>
                                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                </div>
                                <div class="modal-body row g-3">
                                    <div class="col-sm-6">
                                        <label for="meal_date" class="form-label">Ngày ăn</label>
                                        <input id="meal_date" type="date" name="meal_date" class="form-control" min="{{ $defaultRegDate }}" max="{{ $maxRegDate }}" value="{{ old('meal_date', $defaultRegDate) }}" required>
                                    </div>
                                    <div class="col-sm-6">
                                        <label for="meal_type" class="form-label">Ca ăn</label>
                                        <select id="meal_type" name="meal_type" class="form-select" required>
                                            <option value="">Chọn bữa ăn</option>
                                            <option value="lunch" @selected(old('meal_type', 'lunch') === 'lunch')>Bữa trưa</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle me-1"></i>Xác nhận đăng ký</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endif

                @if ($screen === 'notices')
                <section class="card portal-panel" id="employee-notices">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-megaphone"></i></span>
                            <span>
                                <strong>Thông báo & thực đơn mới</strong>
                                <small>Cập nhật từ quản trị viên và bộ phận bếp</small>
                            </span>
                        </div>
                        <a href="{{ route('notifications.index') }}" class="btn btn-sm btn-outline-primary">Tất cả</a>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="employee_notice_search">Tìm thông báo</label>
                            <input class="form-control" id="employee_notice_search" type="search" maxlength="100" placeholder="Tiêu đề hoặc nội dung" data-filter-control="search">
                        </div>
                        @foreach ($notifications as $notification)
                            <article class="employee-notice-item" data-filter-item>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <span class="badge text-bg-primary">Thực đơn</span>
                                    <time class="small text-muted text-nowrap">{{ optional($notification->created_at)->format('d/m/Y') }}</time>
                                </div>
                                <h3 class="h6 fw-bold mb-1">{{ $notification->title }}</h3>
                                <p class="small text-muted mb-0 pre-line">{{ $notification->message }}</p>
                            </article>
                        @endforeach

                        @forelse ($notices as $notice)
                            <article class="employee-notice-item" data-filter-item>
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <span class="badge text-bg-light border">Thông báo</span>
                                    <time class="small text-muted text-nowrap">{{ optional($notice->created_at)->format('d/m/Y') }}</time>
                                </div>
                                <h3 class="h6 fw-bold mb-1">{{ $notice->title }}</h3>
                                <p class="small text-muted mb-0 pre-line">{{ $notice->content }}</p>
                            </article>
                        @empty
                            @if ($notifications->isEmpty())
                                <div class="portal-empty-state py-3">
                                    <i class="bi bi-bell-slash"></i>
                                    <span>Hiện chưa có thông báo mới.</span>
                                </div>
                            @endif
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
    const tabs = document.querySelectorAll('[data-menu-tab]');
    const panels = document.querySelectorAll('[data-menu-panel]');
    tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
            const target = tab.dataset.menuTab;
            tabs.forEach((btn) => {
                const active = btn.dataset.menuTab === target;
                btn.classList.toggle('active', active);
                btn.setAttribute('aria-selected', String(active));
            });
            panels.forEach((panel) => {
                panel.classList.toggle('d-none', panel.dataset.menuPanel !== target);
            });
        });
    });

})();
</script>
@endpush

@if ($screen === 'menu')
    @push('scripts')
        @vite('resources/js/qr.js')
    @endpush
@endif


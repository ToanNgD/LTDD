@extends('layouts.app')

@section('title', 'Nhân viên | QLBA CPC1')

@section('content')
    @php
        $user = auth()->user();
        $displayName = $user->full_name ?: $user->email;
        $employeeCode = $user->employee_code ?: 'Chưa cập nhật mã NV';
        $cutoffTime = $registrationCutoff;
        $regDays = (int) $registrationOpenDays;
        $employeePageTitles = [
            // Bếp/Admin mở trang này từ nhóm "Nghiệp vụ nhân viên" nên ghi rõ là tổng quan cá nhân.
            'overview' => auth()->user()->hasRole('kitchen_staff', 'admin', 'admin_limited') ? 'Tổng quan cá nhân' : 'Tổng quan',
            'menu' => 'Thực đơn & đăng ký suất ăn',
            'complaints' => 'Phản hồi của tôi',
            'notices' => 'Thông báo bảng tin',
            'transfers' => 'Nhượng suất & chờ',
        ];
        $isPastTodayCutoff = now()->greaterThan(today()->setTimeFromTimeString($cutoffTime));
        $defaultRegDate = $isPastTodayCutoff ? today()->addDay()->toDateString() : today()->toDateString();
        $maxRegDate = today()->addDays($regDays)->toDateString();

        $weekStart = $overviewWeekStart;
        $weekDays = $overviewDays;

        $mealTypeLabels = [
            'lunch' => 'Bữa trưa',
        ];
        $mealStatusLabels = [
            'registered' => 'Đã đăng ký',
            'checked_in' => 'Đã check-in',
            'no_show' => 'No-show',
            'cancelled' => 'Đã hủy',
            'transferred' => 'Đã nhượng',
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
            'pending' => 'Chờ xử lý',
            'escalated_admin' => 'Chờ Admin',
            'resolved' => 'Đã xử lý',
        ];
        $complaintStatusClasses = [
            'pending' => 'text-bg-warning',
            'escalated_admin' => 'text-bg-danger',
            'resolved' => 'text-bg-success',
        ];
    @endphp

    <div class="portal-page employee-dashboard" data-list-filter>
        @if ($screen === 'menu')
            @include('layouts.partials.page-tabs', ['set' => 'my-meals'])
        @endif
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
                ['label' => 'No-show', 'value' => $monthlyStats['noShow'], 'icon' => 'bi-calendar-x', 'color' => 'red'],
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
                <strong><i class="bi bi-calendar-week me-2 text-primary"></i>Lịch suất ăn {{ $weekStart->isSameWeek(today()) ? 'tuần này' : 'tuần' }}</strong>
                <span class="small text-muted">{{ $weekStart->format('d/m') }} – {{ $weekStart->copy()->addDays(6)->format('d/m/Y') }}</span>
                <div class="employee-week-nav">
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('employee.dashboard', ['week' => $weekStart->copy()->subWeek()->toDateString()]) }}" aria-label="Tuần trước" title="Tuần trước"><i class="bi bi-chevron-left"></i></a>
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.dashboard') }}">Tuần này</a>
                    <a class="btn btn-sm btn-outline-secondary" href="{{ route('employee.dashboard', ['week' => $weekStart->copy()->addWeek()->toDateString()]) }}" aria-label="Tuần sau" title="Tuần sau"><i class="bi bi-chevron-right"></i></a>
                </div>
            </div>
            <div class="employee-week-days">
                @foreach ($weekDays as $weekDay)
                    @php
                        $date = $weekDay['date'];
                        $dayMeal = $weekDay['meal'];
                        [$dayStatus, $statusBadgeClass] = match ($dayMeal?->status) {
                            'checked_in' => ['Đã check-in', 'employee-week-status--checked'],
                            'registered' => ['Bữa trưa', 'employee-week-status--active'],
                            'no_show' => ['No-show', 'employee-week-status--noshow'],
                            'transferred' => ['Đã nhượng', 'employee-week-status--cancelled'],
                            'cancelled' => ['Đã hủy', 'employee-week-status--cancelled'],
                            default => [$date->lt(today()) ? 'Đã qua' : 'Chưa đặt', 'employee-week-status--idle'],
                        };
                    @endphp
                    {{-- Bấm vào ngày: có suất thì mở chi tiết suất, chưa có thì mở thực đơn ngày đó để xem và đăng ký. --}}
                    @if ($dayMeal)
                        <button type="button" class="employee-week-day {{ $date->isToday() ? 'is-today' : '' }}" data-bs-toggle="modal" data-bs-target="#overview-detail-{{ $dayMeal->id }}" title="Xem suất ăn {{ \App\Support\VnDate::label($date) }}">
                    @else
                        <a class="employee-week-day {{ $date->isToday() ? 'is-today' : '' }}" href="{{ route('employee.screens.show', ['screen' => 'menu', 'date' => $date->toDateString()]) }}" title="Xem thực đơn {{ \App\Support\VnDate::label($date) }}">
                    @endif
                        <span class="employee-week-label">{{ \App\Support\VnDate::short($date) }}</span>
                        <strong class="employee-week-num">{{ $date->format('d') }}</strong>
                        <span class="employee-week-status {{ $statusBadgeClass }}">{{ $dayStatus }}</span>
                    @if ($dayMeal)
                        </button>
                    @else
                        </a>
                    @endif
                @endforeach
            </div>
            <p class="small text-muted mb-0 mt-2">Bấm vào một ngày để xem suất ăn đã đăng ký; ngày chưa đăng ký sẽ mở thực đơn của ngày đó.</p>
        </section>
        @include('meals.partials.meal-modals', ['modalMeals' => $modalMeals, 'mealDetails' => $mealDetails, 'prefix' => 'overview'])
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
                        <span class="badge rounded-pill text-bg-primary">{{ $menus->count() }} ngày có thực đơn</span>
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
                        @php
                            // Mặc định chọn hôm nay nếu nằm trong tuần đang xem; ngược lại chọn ngày đầu.
                            $activeMenuDate = ($menuDays->first(fn ($day) => $day['date']->isToday()) ?? $menuDays->first())['date']->toDateString();
                        @endphp
                        <div class="menu-day-tabs" role="tablist" aria-label="Chọn ngày xem thực đơn">
                            @foreach ($menuDays as $menuDay)
                                @php
                                    $menuDate = $menuDay['date'];
                                    $tabMeal = $menuDay['meal'];
                                    $isRegisteredDay = $tabMeal && in_array($tabMeal->status, ['registered', 'checked_in'], true);
                                    $isActiveTab = $menuDate->toDateString() === $activeMenuDate;
                                @endphp
                                <button type="button" class="menu-day-tab {{ $isActiveTab ? 'active' : '' }} {{ $isRegisteredDay ? 'is-registered' : '' }}" data-menu-tab="{{ $menuDate->toDateString() }}" role="tab" aria-selected="{{ $isActiveTab ? 'true' : 'false' }}" title="{{ \App\Support\VnDate::label($menuDate) }}{{ $isRegisteredDay ? ' · Đã đăng ký' : '' }}">
                                    <span>{{ $menuDate->isToday() ? 'Hôm nay' : \App\Support\VnDate::short($menuDate) }}</span>
                                    <strong>{{ $menuDate->format('d/m') }}</strong>
                                    @if ($isRegisteredDay)
                                        <small class="menu-day-tab-flag"><i class="bi bi-check2-circle"></i> Đã đăng ký</small>
                                    @endif
                                </button>
                            @endforeach
                        </div>

                        @foreach ($menuDays as $menuDay)
                            @php
                                $menuDate = $menuDay['date'];
                                $dateStr = $menuDate->toDateString();
                                $existingMeal = $menuDay['meal'] && in_array($menuDay['meal']->status, ['registered', 'checked_in', 'no_show'], true) ? $menuDay['meal'] : null;
                                [$windowStart, $windowEnd] = $menuDay['window'];
                                $registrationNotOpen = now()->lt($windowStart);
                            @endphp
                            <div class="menu-day-panel {{ $dateStr === $activeMenuDate ? '' : 'd-none' }}" data-menu-panel="{{ $dateStr }}">
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="fw-bold">{{ \App\Support\VnDate::weekday($menuDate) }}, {{ $menuDate->format('d/m/Y') }}</span>
                                        <span class="badge {{ $menuDay['label_class'] }}">{{ $menuDay['label'] }}</span>
                                    </div>
                                    @if ($existingMeal)
                                        <button class="btn btn-sm btn-outline-success" type="button" data-bs-toggle="modal" data-bs-target="#meal-detail-{{ $existingMeal->id }}">{{ ['checked_in' => 'Đã check-in', 'no_show' => 'No-show'][$existingMeal->status] ?? 'Đã đăng ký' }} · Xem suất ăn</button>
                                    @elseif (! $menuDay['is_open'])
                                        <span class="text-muted small">Không phục vụ{{ $menuDay['closed_reason'] ? ' ('.$menuDay['closed_reason'].')' : '' }}</span>
                                    @elseif ($menuDay['can_register'])
                                        <form method="POST" action="{{ route('employee.meals.store') }}">
                                            @csrf
                                            <input type="hidden" name="meal_date" value="{{ $dateStr }}">
                                            <input type="hidden" name="meal_type" value="lunch">
                                            <button class="btn btn-sm btn-primary" type="submit"><i class="bi bi-calendar-plus me-1"></i>Đăng ký ngày này</button>
                                        </form>
                                    @else
                                        <span class="text-muted small">{{ $registrationNotOpen ? 'Chưa mở đăng ký (mở từ 00:00 ngày '.$windowStart->format('d/m').')' : 'Đã hết hạn đăng ký' }}</span>
                                    @endif
                                </div>

                                <div class="employee-menu-item h-100">
                                    <div class="employee-menu-item-head">
                                        <span class="employee-menu-item-label"><i class="bi bi-sun"></i>Ca trưa</span>
                                    </div>
                                    @if ($menuDay['dishes'] !== null)
                                        <div class="employee-menu-item-name pre-line">{{ $menuDay['dishes'] ?: 'Chưa cập nhật món' }}</div>
                                        @if ($menuDay['source_date'])
                                            <div class="small text-muted mt-1">Thực đơn dự phòng lấy từ ngày {{ $menuDay['source_date']->format('d/m/Y') }}.</div>
                                        @endif
                                    @elseif ($menuDay['is_open'])
                                        {{-- S09: hướng dẫn theo trạng thái đăng ký của ngày, không mặc định "vẫn đăng ký được". --}}
                                        <div class="text-muted">
                                            @if ($existingMeal)
                                                Chưa có thực đơn được công bố cho ngày này. Suất ăn bạn đã đăng ký vẫn giữ nguyên.
                                            @elseif ($menuDay['can_register'])
                                                Chưa có thực đơn được công bố. Bạn vẫn có thể đăng ký suất ăn cho ngày này vì đăng ký không phụ thuộc thực đơn.
                                            @elseif ($registrationNotOpen)
                                                Chưa có thực đơn. Ngày này chưa mở đăng ký; bạn có thể đăng ký từ 00:00 ngày {{ $windowStart->format('d/m/Y') }}.
                                            @else
                                                Chưa có thực đơn. Đã hết hạn đăng ký ngày này (hạn chót {{ $windowEnd->format('H:i') }} ngày {{ $windowEnd->format('d/m/Y') }}), hiện không thể đăng ký.
                                            @endif
                                        </div>
                                    @else
                                        <div class="text-muted">Bếp không phục vụ ngày này.</div>
                                    @endif
                                </div>

                                @if ($menuDay['note'])
                                    <div class="mt-3 p-2 px-3 rounded-3 bg-light border small text-secondary">
                                        <i class="bi bi-chat-dots me-1 text-primary"></i><strong>Ghi chú:</strong> {{ $menuDay['note'] }}
                                    </div>
                                @endif
                                @if ($menuDay['is_open'])
                                    <p class="small text-muted mt-2 mb-0">Đăng ký từ 00:00 ngày {{ $windowStart->format('d/m') }} đến hết {{ $windowEnd->format('H:i') }} ngày {{ $menuDate->format('d/m') }}; hủy trước 00:00 ngày ăn.</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
                @endif

                @if ($screen === 'complaints')
                <section class="card portal-panel" id="employee-complaints">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon portal-panel-icon--amber"><i class="bi bi-chat-left-text"></i></span>
                            <span>
                                <strong>Phản hồi của tôi</strong>
                                <small>Gửi tối đa một phản hồi cho mỗi suất đã nhận, trong {{ $feedbackWindowHours }} giờ kể từ lúc check-in</small>
                            </span>
                        </div>
                        <span class="badge rounded-pill text-bg-light border">{{ $complaints->total() }} phản hồi</span>
                        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#employee-complaint-modal" @disabled($feedbackEligibleMeals->isEmpty())>
                            <i class="bi bi-plus-lg me-1"></i>Gửi phản hồi
                        </button>
                    </div>
                    <div class="card-body">
                        @if ($feedbackEligibleMeals->isEmpty())
                            <p class="small text-muted">Hiện không có suất ăn nào còn trong thời hạn gửi phản hồi.</p>
                        @endif
                        <div class="list-filter-bar mb-3 px-0">
                            <div class="flex-grow-1">
                                <label class="form-label" for="employee_complaint_search">Tìm phản hồi</label>
                                <input class="form-control" id="employee_complaint_search" type="search" maxlength="100" placeholder="Nội dung hoặc phân loại" data-filter-control="search">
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
                                        @if ($complaint->category)<span class="badge text-bg-light border me-1">{{ $complaint->category }}</span>@endif
                                        <span class="small text-muted">
                                            Ngày ăn: {{ $complaint->mealRegistration?->serve_date?->format('d/m/Y') ?: '—' }} · Gửi: {{ optional($complaint->created_at)->format('H:i d/m/Y') }}
                                        </span>
                                    </div>
                                    <span class="badge rounded-pill {{ $complaintStatusClasses[$complaint->status] ?? 'text-bg-secondary' }}">
                                        {{ $complaintStatusLabels[$complaint->status] ?? $complaint->status }}
                                    </span>
                                </div>
                                <div class="fw-medium mt-2 pre-line">{{ $complaint->content }}</div>

                                @if ($complaint->image_path)
                                    <div class="employee-evidence-thumbs">
                                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" target="_blank" rel="noopener noreferrer">
                                            <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" alt="Ảnh đính kèm phản hồi" loading="lazy">
                                        </a>
                                    </div>
                                @endif

                                @if ($complaint->reply_content)
                                    <div class="complaint-reply-box">
                                        <strong>Câu trả lời</strong>
                                        <span class="small text-muted">({{ $complaint->replier?->full_name ?: 'Bộ phận phụ trách' }} · {{ $complaint->replied_at?->format('H:i d/m/Y') }})</span>:
                                        <span class="pre-line">{{ $complaint->reply_content }}</span>
                                    </div>
                                @endif
                            </article>
                        @empty
                            <div class="portal-empty-state py-3">
                                <i class="bi bi-chat-square-heart"></i>
                                <span>Bạn chưa gửi phản hồi nào.</span>
                            </div>
                        @endforelse
                        <div class="mt-3">{{ $complaints->links('pagination::bootstrap-5') }}</div>
                    </div>
                    <div class="modal fade" id="employee-complaint-modal" tabindex="-1" aria-labelledby="employee-complaint-title" aria-hidden="true">
                        <div class="modal-dialog modal-lg">
                            <div class="modal-content">
                                <form method="POST" action="{{ route('employee.complaints.store') }}" enctype="multipart/form-data" data-feedback-form>
                                    @csrf
                                    <div class="modal-header">
                                        <h2 class="modal-title fs-5" id="employee-complaint-title">Gửi phản hồi suất ăn</h2>
                                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                    </div>
                                    <div class="modal-body row g-3">
                                        <div class="col-md-5">
                                            <label for="complaint_date" class="form-label">Suất ăn đã nhận</label>
                                            <select id="complaint_date" name="meal_registration_id" class="form-select" required>
                                                <option value="">Chọn suất đã nhận</option>
                                                @foreach ($feedbackEligibleMeals as $eligibleMeal)
                                                    <option value="{{ $eligibleMeal->id }}" @selected((string) old('meal_registration_id') === (string) $eligibleMeal->id)>{{ $eligibleMeal->serve_date->format('d/m/Y') }} · nhận lúc {{ $eligibleMeal->checkin?->checked_at?->format('H:i') }} · hạn {{ $eligibleMeal->checkin?->checked_at?->copy()->addHours($feedbackWindowHours)->format('H:i d/m') }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-7">
                                            <label for="complaint_type" class="form-label">Phân loại <span class="text-muted fw-normal">(tùy chọn)</span></label>
                                            <select id="complaint_type" name="category" class="form-select">
                                                <option value="">Không phân loại</option>
                                                @foreach (['Chất lượng món ăn', 'Khẩu phần', 'Vệ sinh', 'Thái độ phục vụ', 'Khác'] as $category)
                                                    <option value="{{ $category }}" @selected(old('category') === $category)>{{ $category }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label for="complaint_content" class="form-label">Nội dung phản hồi</label>
                                            <textarea id="complaint_content" name="content" class="form-control" rows="3" maxlength="5000" placeholder="Mô tả cụ thể nhận xét hoặc đề xuất cải thiện..." required>{{ old('content') }}</textarea>
                                        </div>
                                        <div class="col-12">
                                            <label for="evidence_images" class="form-label">Ảnh đính kèm <span class="text-muted fw-normal">(tùy chọn · JPG, PNG, WEBP · tối đa 4 MB)</span></label>
                                            <input id="evidence_images" type="file" name="image" class="form-control" accept="image/jpeg,image/png,image/webp" data-feedback-image>
                                            <div class="mt-2 d-none" data-feedback-preview>
                                                <img alt="Xem trước ảnh đính kèm" class="img-thumbnail" style="max-height: 160px">
                                                <button class="btn btn-sm btn-outline-danger ms-2" type="button" data-feedback-remove>Xóa ảnh</button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi phản hồi</button>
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
                                <strong>Suất ăn sắp tới của bạn</strong>
                                <small>Bấm vào một dòng để xem chi tiết; Xem QR nhận suất mở mã QR; hủy trước 00:00 ngày ăn hoặc đổi ngày</small>
                            </span>
                        </div>
                        <div class="d-flex gap-2 flex-wrap">
                            <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#meal-registration-modal">
                                <i class="bi bi-plus-lg me-1"></i>Đăng ký suất ăn
                            </button>
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('employee.meals.history') }}">
                                <i class="bi bi-clock-history me-1"></i>Lịch sử suất ăn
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
                                    <tr class="is-clickable-row" data-filter-item data-filter-date="{{ $meal->serve_date->toDateString() }}" data-filter-status="{{ $meal->status }}" data-row-modal="#meal-detail-{{ $meal->id }}" tabindex="0" title="Bấm để xem chi tiết suất ăn">
                                        <td class="fw-semibold text-nowrap">{{ \App\Support\VnDate::label($meal->serve_date) }}</td>
                                        <td>{{ $mealTypeLabels[$meal->shift] ?? $meal->shift }}</td>
                                        <td><span class="badge rounded-pill {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $mealStatusLabels[$meal->status] ?? $meal->status }}</span></td>
                                        <td class="text-end">
                                            @include('meals.partials.meal-actions', ['meal' => $meal])
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4"><div class="portal-empty-state"><i class="bi bi-calendar-plus"></i><span>Bạn chưa đăng ký suất ăn sắp tới.</span></div></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
                @include('meals.partials.meal-modals', ['modalMeals' => $modalMeals, 'mealDetails' => $mealDetails, 'prefix' => 'meal'])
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
    const imageInput = document.querySelector('[data-feedback-image]');
    const preview = document.querySelector('[data-feedback-preview]');
    if (imageInput && preview) {
        imageInput.addEventListener('change', () => {
            const file = imageInput.files?.[0];
            if (!file) { preview.classList.add('d-none'); return; }
            if (file.size > 4 * 1024 * 1024) { alert('Ảnh tối đa 4 MB.'); imageInput.value = ''; preview.classList.add('d-none'); return; }
            preview.querySelector('img').src = URL.createObjectURL(file);
            preview.classList.remove('d-none');
        });
        preview.querySelector('[data-feedback-remove]').addEventListener('click', () => { imageInput.value = ''; preview.classList.add('d-none'); });
    }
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

@if (in_array($screen, ['menu', 'overview'], true))
    @push('scripts')
        @vite('resources/js/qr.js')
    @endpush
@endif


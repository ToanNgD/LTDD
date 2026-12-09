@extends('layouts.app')

@section('title', 'Dashboard nhân viên')

@section('content')
    @php
        $profile = auth()->user()->employeeProfile;
        $displayName = $profile?->full_name ?: auth()->user()->name ?: auth()->user()->email;
        $nextMenu = $menus->first();
        $weekStart = today()->startOfWeek();
        $weekDays = collect();
        foreach (range(0, 6) as $offset) {
            $date = $weekStart->copy()->addDays($offset);
            $weekDays->push([
                'date' => $date,
                'weekday' => $date->dayOfWeekIso === 7 ? 'CN' : 'T'.$date->dayOfWeekIso,
                'meals' => $meals->filter(fn ($meal) => $meal->meal_date->isSameDay($date)),
            ]);
        }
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
    @endphp

    <div class="employee-dashboard">
        <div class="alert alert-warning employee-deadline-alert d-flex align-items-center gap-3 mb-4">
            <i class="bi bi-alarm fs-3"></i>
            <div>
                <strong>Hạn chót đăng ký suất ăn hôm nay:</strong>
                <span>{{ config('qlba.meal_registration_cutoff', '08:00') }}</span>
                <div class="small">Qua giờ này, bạn chỉ có thể đăng ký suất ăn cho ngày mai.</div>
            </div>
        </div>

        <section class="employee-user-info-bar mb-4">
            <div class="employee-user-pill">
                <span class="employee-avatar"><i class="bi bi-person-fill"></i></span>
                <div>
                    <div class="small text-muted">Cổng thông tin nhân viên</div>
                    <h1 class="h5 mb-0">Xin chào, {{ $displayName }}</h1>
                </div>
            </div>
            <div class="employee-user-meta">
                <span><i class="bi bi-person-badge me-1"></i>{{ $profile?->student_id_no ?: $profile?->registration_no ?: 'Chưa cập nhật mã nhân viên' }}</span>
                <span><i class="bi bi-envelope me-1"></i>{{ auth()->user()->email }}</span>
                @if ($profile?->department)
                    <span><i class="bi bi-building me-1"></i>{{ $profile->department }}</span>
                @endif
            </div>
            <a href="{{ route('profile.edit') }}" class="btn btn-light text-primary fw-semibold">
                <i class="bi bi-person-gear me-1"></i> Hồ sơ
            </a>
        </section>

        <div class="dashboard-section-label">Thống kê tháng {{ now()->format('m/Y') }}</div>
        <div class="row g-3 mb-4">
            @foreach ([
                ['label' => 'Suất đã đăng ký', 'value' => $monthlyStats['registered'], 'icon' => 'bi-calendar-check', 'color' => 'primary'],
                ['label' => 'Đã check-in', 'value' => $monthlyStats['checkedIn'], 'icon' => 'bi-check-circle', 'color' => 'success'],
                ['label' => 'Vắng mặt', 'value' => $monthlyStats['noShow'], 'icon' => 'bi-calendar-x', 'color' => 'danger'],
                ['label' => 'Đã hủy', 'value' => $monthlyStats['cancelled'], 'icon' => 'bi-x-circle', 'color' => 'secondary'],
            ] as $stat)
                <div class="col-6 col-xl-3">
                    <div class="employee-month-stat employee-month-stat-{{ $stat['color'] }} h-100">
                        <span class="dashboard-stat-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                        <div class="dashboard-stat-label">{{ $stat['label'] }}</div>
                        <div class="dashboard-stat-value">{{ $stat['value'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <section class="employee-week-strip mb-4" aria-label="Tình trạng đăng ký trong tuần">
            <div class="employee-week-strip-heading">
                <strong><i class="bi bi-calendar-week me-2"></i>Tuần này</strong>
                <span class="small text-muted">{{ $weekStart->format('d/m') }} – {{ $weekStart->copy()->addDays(6)->format('d/m/Y') }}</span>
            </div>
            <div class="employee-week-days">
                @foreach ($weekDays as $weekDay)
                    @php
                        $date = $weekDay['date'];
                        $dayMeals = $weekDay['meals'];
                        $hasActiveMeal = $dayMeals->contains(fn ($meal) => in_array($meal->status, ['registered', 'checked_in'], true));
                        $hasNoShow = $dayMeals->contains(fn ($meal) => $meal->status === 'no_show');
                        $hasCancelledMeal = $dayMeals->contains(fn ($meal) => $meal->status === 'cancelled');
                        $dayStatus = $hasActiveMeal ? 'Đã đăng ký' : ($hasNoShow ? 'Vắng mặt' : ($hasCancelledMeal ? 'Đã hủy' : ($date->lt(today()) ? 'Đã qua' : 'Chưa đăng ký')));
                        $dayStatusClass = $hasActiveMeal ? 'text-primary' : ($hasNoShow ? 'text-danger' : 'text-muted');
                    @endphp
                    <div class="employee-week-day {{ $date->isToday() ? 'is-today' : '' }}">
                        <span>{{ $weekDay['weekday'] }}</span>
                        <strong>{{ $date->format('d') }}</strong>
                        <small class="{{ $dayStatusClass }}">{{ $dayStatus }}</small>
                    </div>
                @endforeach
            </div>
        </section>

        <div class="row g-4 align-items-start">
            <aside class="col-lg-3">
                <nav class="employee-dashboard-nav card">
                    <div class="card-header"><i class="bi bi-grid me-2"></i>Menu chức năng</div>
                    <div class="list-group list-group-flush">
                        <a class="list-group-item list-group-item-action active" href="#meal-registration"><i class="bi bi-calendar-plus"></i> Đăng ký suất ăn</a>
                        <a class="list-group-item list-group-item-action" href="#meal-history"><i class="bi bi-clock-history"></i> Lịch sử suất ăn</a>
                        <a class="list-group-item list-group-item-action" href="#meal-menu"><i class="bi bi-menu-button-wide"></i> Thực đơn</a>
                        <a class="list-group-item list-group-item-action" href="#employee-notices"><i class="bi bi-megaphone"></i> Thông báo</a>
                        <a class="list-group-item list-group-item-action" href="#employee-complaints"><i class="bi bi-chat-left-text"></i> Góp ý / khiếu nại</a>
                    </div>
                </nav>

                <div class="card employee-quick-note mt-3">
                    <div class="card-body">
                        <div class="fw-semibold mb-2"><i class="bi bi-info-circle me-2 text-primary"></i>Lưu ý</div>
                        <p class="small text-muted mb-0">Kiểm tra lại ngày và loại bữa trước khi xác nhận. Suất ăn đã đăng ký có thể được hủy trước thời hạn cho phép.</p>
                    </div>
                </div>
            </aside>

            <div class="col-lg-9">
                <section class="card employee-menu-preview mb-4" id="meal-menu">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div><i class="bi bi-journal-richtext me-2"></i>Thực đơn ngày gần nhất</div>
                        @if ($nextMenu)
                            <span class="badge text-bg-light">{{ \Illuminate\Support\Carbon::parse($nextMenu->menu_date)->format('d/m/Y') }}</span>
                        @endif
                    </div>
                    <div class="card-body">
                        @if ($nextMenu)
                            <div class="row g-3">
                                @foreach (['lunch' => 'Bữa trưa', 'dinner' => 'Bữa tối'] as $mealType => $mealLabel)
                                    <div class="col-md-6">
                                        <div class="employee-menu-item h-100">
                                            <div class="employee-menu-item-label">{{ $mealLabel }}</div>
                                            <div class="employee-menu-item-name">{{ $nextMenu->{$mealType} ?: 'Chưa cập nhật thực đơn' }}</div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="text-center text-muted py-3">
                                <i class="bi bi-calendar2-week fs-3 d-block mb-2"></i>
                                Chưa có thực đơn sắp tới.
                            </div>
                        @endif
                    </div>
                </section>

                <section class="card employee-registration-card mb-4" id="meal-registration">
                    <div class="card-header"><i class="bi bi-calendar-plus me-2"></i>Đăng ký suất ăn</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('employee.meals.store') }}" class="row g-3 align-items-end">
                            @csrf
                            <div class="col-md-5">
                                <label for="meal_date" class="form-label">Ngày ăn</label>
                                <input id="meal_date" type="date" name="meal_date" class="form-control" min="{{ today()->toDateString() }}" max="{{ today()->addDays(config('qlba.meal_registration_days'))->toDateString() }}" value="{{ old('meal_date') }}" required>
                            </div>
                            <div class="col-md-4">
                                <label for="meal_type" class="form-label">Bữa ăn</label>
                                <select id="meal_type" name="meal_type" class="form-select" required>
                                    <option value="">Chọn bữa ăn</option>
                                    <option value="lunch" @selected(old('meal_type') === 'lunch')>Bữa trưa</option>
                                    <option value="dinner" @selected(old('meal_type') === 'dinner')>Bữa tối</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-check2-circle me-1"></i>Đăng ký</button>
                            </div>
                        </form>

                        <hr class="my-4">

                        <h3 class="h6 mb-3"><i class="bi bi-people me-2 text-primary"></i>Đặt suất cho khách</h3>
                        <form method="POST" action="{{ route('employee.guest-bookings.store') }}" class="row g-3 align-items-end">
                            @csrf
                            <div class="col-md-5">
                                <label for="booking_date" class="form-label">Ngày ăn</label>
                                <input id="booking_date" type="date" name="booking_date" class="form-control" min="{{ today()->addDay()->toDateString() }}" value="{{ old('booking_date') }}" required>
                            </div>
                            <div class="col-md-4">
                                <label for="guest_quantity" class="form-label">Số suất</label>
                                <input id="guest_quantity" type="number" name="quantity" class="form-control" min="1" max="500" value="{{ old('quantity', 1) }}" required>
                            </div>
                            <div class="col-md-3">
                                <button class="btn btn-outline-primary w-100" type="submit"><i class="bi bi-person-plus me-1"></i>Đặt suất</button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card mb-4" id="meal-history">
                    <div class="card-header"><i class="bi bi-clock-history me-2"></i>Suất ăn sắp tới</div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Ngày ăn</th><th>Bữa</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                            <tbody>
                                @forelse ($meals as $meal)
                                    <tr>
                                        <td>{{ \Illuminate\Support\Carbon::parse($meal->meal_date)->format('d/m/Y') }}</td>
                                        <td>{{ $meal->meal_type === 'lunch' ? 'Bữa trưa' : ($meal->meal_type === 'dinner' ? 'Bữa tối' : 'Trưa và tối') }}</td>
                                        <td><span class="badge {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $mealStatusLabels[$meal->status] ?? $meal->status }}</span></td>
                                        <td class="text-end">
                                            @if ($meal->status === 'registered')
                                                        <form method="POST" action="{{ route('employee.meals.cancel') }}" class="d-inline-flex gap-1" onsubmit="return confirm('Bạn có chắc muốn hủy suất ăn này?')">
                                                    @csrf
                                                            @method('DELETE')
                                                            <input type="hidden" name="meal_date" value="{{ \Illuminate\Support\Carbon::parse($meal->meal_date)->toDateString() }}">
                                                            @if ($meal->meal_type === 'both')
                                                                <button class="btn btn-sm btn-outline-danger" type="submit" name="meal_type" value="lunch">Hủy trưa</button>
                                                                <button class="btn btn-sm btn-outline-danger" type="submit" name="meal_type" value="dinner">Hủy tối</button>
                                                            @else
                                                                <input type="hidden" name="meal_type" value="{{ $meal->meal_type }}">
                                                                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-x-lg me-1"></i>Hủy suất</button>
                                                            @endif
                                                </form>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="text-center text-muted py-4">Bạn chưa đăng ký suất ăn sắp tới.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($mealHistory->isNotEmpty())
                        <div class="card-body border-top">
                            <h3 class="h6 mb-3">Lịch sử đã dùng</h3>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead><tr><th>Ngày ăn</th><th>Bữa</th><th>Trạng thái</th></tr></thead>
                                    <tbody>
                                        @foreach ($mealHistory as $meal)
                                            <tr>
                                                <td>{{ \Illuminate\Support\Carbon::parse($meal->meal_date)->format('d/m/Y') }}</td>
                                                <td>{{ $meal->meal_type === 'lunch' ? 'Bữa trưa' : ($meal->meal_type === 'dinner' ? 'Bữa tối' : 'Trưa và tối') }}</td>
                                                <td><span class="badge {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $mealStatusLabels[$meal->status] ?? $meal->status }}</span></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if ($guestBookings->isNotEmpty())
                        <div class="card-body border-top">
                            <h3 class="h6 mb-3">Suất ăn khách đã đặt</h3>
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead><tr><th>Ngày ăn</th><th>Số suất</th><th>Chi phí</th><th></th></tr></thead>
                                    <tbody>
                                        @foreach ($guestBookings as $booking)
                                            <tr>
                                                <td>{{ $booking->booking_date->format('d/m/Y') }}</td>
                                                <td>{{ $booking->quantity }}</td>
                                                <td>{{ number_format((float) $booking->total_cost) }} ₫</td>
                                                <td class="text-end">
                                                    <form method="POST" action="{{ route('employee.guest-bookings.cancel', $booking) }}" onsubmit="return confirm('Bạn có chắc muốn hủy các suất khách này?')">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-x-lg me-1"></i>Hủy</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </section>

                <section class="card mb-4" id="employee-notices">
                    <div class="card-header"><i class="bi bi-megaphone me-2"></i>Thông báo mới</div>
                    <div class="card-body">
                        @foreach ($menuNotifications as $notification)
                            <article class="employee-notice-item">
                                <div class="d-flex justify-content-between gap-3">
                                    <h3 class="h6 mb-1">{{ $notification->title }}</h3>
                                    <time class="small text-muted text-nowrap">{{ optional($notification->created_at)->format('d/m/Y') }}</time>
                                </div>
                                <p class="text-muted mb-0">{{ $notification->message }}</p>
                            </article>
                        @endforeach
                        @forelse ($notices as $notice)
                            <article class="employee-notice-item">
                                <div class="d-flex justify-content-between gap-3">
                                    <h3 class="h6 mb-1">{{ $notice->title }}</h3>
                                    <time class="small text-muted text-nowrap">{{ optional($notice->created_at)->format('d/m/Y') }}</time>
                                </div>
                                <p class="text-muted mb-0">{{ $notice->content }}</p>
                            </article>
                        @empty
                            @if ($menuNotifications->isEmpty())
                                <div class="text-muted text-center py-3">Hiện chưa có thông báo.</div>
                            @endif
                        @endforelse
                    </div>
                </section>

                <section class="card" id="employee-complaints">
                    <div class="card-header"><i class="bi bi-chat-left-text me-2"></i>Góp ý / khiếu nại</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('employee.complaints.store') }}" class="row g-3 mb-4" enctype="multipart/form-data">
                            @csrf
                            <div class="col-md-5">
                                <label for="complaint_date" class="form-label">Ngày ăn liên quan</label>
                                <input id="complaint_date" type="date" name="meal_date" class="form-control" min="{{ today()->subDays(2)->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('meal_date', today()->toDateString()) }}" required>
                            </div>
                            <div class="col-md-7">
                                <label for="complaint_type" class="form-label">Loại góp ý / khiếu nại</label>
                                <input id="complaint_type" name="complaint_type" class="form-control" maxlength="100" value="{{ old('complaint_type') }}" placeholder="Ví dụ: Chất lượng món ăn" required>
                            </div>
                            <div class="col-12">
                                <label for="complaint_content" class="form-label">Nội dung gửi đến bộ phận phụ trách</label>
                                <textarea id="complaint_content" name="content" class="form-control" rows="3" required>{{ old('content') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label for="evidence_images" class="form-label">Ảnh minh chứng <span class="text-muted fw-normal">(tối đa 5 ảnh)</span></label>
                                <input id="evidence_images" type="file" name="evidence_images[]" class="form-control" accept="image/jpeg,image/png,image/webp" multiple>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi góp ý</button>
                            </div>
                        </form>
                        @forelse ($complaints as $complaint)
                            <article class="employee-notice-item">
                                <div class="d-flex justify-content-between gap-3">
                                    <span class="fw-semibold">{{ $complaint->content }}</span>
                                    <span class="badge text-bg-light">{{ $complaint->status }}</span>
                                </div>
                                <div class="small text-muted mt-1">{{ $complaint->complaint_type }} · {{ optional($complaint->created_date)->format('d/m/Y') }}</div>
                                @if ($complaint->response_note)
                                    <div class="small text-muted mt-2"><strong>Phản hồi:</strong> {{ $complaint->response_note }}</div>
                                @endif
                                @if ($complaint->evidence_images)
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        @foreach ($complaint->evidence_images as $image)
                                            <a class="small" href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image) }}" target="_blank" rel="noopener">Ảnh minh chứng {{ $loop->iteration }}</a>
                                        @endforeach
                                    </div>
                                @endif
                                @if ($complaint->response_note && ! $complaint->response_seen)
                                    <form method="POST" action="{{ route('employee.complaints.seen', $complaint) }}" class="mt-2">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-check2 me-1"></i>Đã xem phản hồi</button>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <p class="text-muted mb-0">Bạn chưa gửi góp ý nào.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection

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
            'pending_approval' => 'Chờ duyệt',
            'approved' => 'Đã duyệt',
            'rejected' => 'Cần chỉnh sửa',
        ];
        $mealTypeLabels = ['lunch' => 'Bữa trưa', 'dinner' => 'Bữa tối', 'both' => 'Trưa và tối'];
    @endphp

    <div class="kitchen-dashboard">
        <section class="kitchen-welcome-card mb-4">
            <div class="kitchen-welcome-icon"><i class="bi bi-fire"></i></div>
            <div class="flex-grow-1">
                <div class="text-uppercase small opacity-75">Khu vực nhân viên bếp</div>
                <h1 class="h3 mb-1">Vận hành bếp ăn</h1>
                <p class="mb-0 opacity-75">Check-in suất ăn, theo dõi số lượng và cập nhật thực đơn trong ngày.</p>
            </div>
            <a class="btn btn-light text-primary fw-semibold" href="{{ route('kitchen.menu-templates.index') }}">
                <i class="bi bi-calendar2-week me-1"></i>Mẫu thực đơn
            </a>
        </section>

        <div class="alert alert-info kitchen-info-banner mb-4">
            <i class="bi bi-info-circle-fill me-2"></i>
            <strong>Bảng điều khiển bếp ăn:</strong> quản lý check-in suất ăn, theo dõi số lượng và cập nhật thực đơn.
        </div>

        @if ($menuNotifications->isNotEmpty())
            <div class="kitchen-notifications mb-4">
                @foreach ($menuNotifications as $notification)
                    <div class="alert alert-info d-flex gap-2 align-items-start mb-2">
                        <i class="bi bi-bell-fill mt-1"></i>
                        <div><strong>{{ $notification->title }}</strong><div>{{ $notification->message }}</div></div>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="row g-4 align-items-start">
            <div class="col-xl-7">
                <section class="card kitchen-checkin-card mb-4" id="manual-checkin">
                    <div class="card-header">
                        <div><i class="bi bi-upc-scan me-2"></i>Check-in thủ công</div>
                        <span class="badge text-bg-light">Nhập mã nhân viên</span>
                    </div>
                    <div class="card-body">
                        <p class="text-muted mb-4">Tra cứu suất ăn trong ngày và ghi nhận nhân viên đã nhận suất. Dùng xác nhận suất phát sinh nếu nhân viên chưa đăng ký.</p>
                        <form method="POST" action="{{ route('kitchen.checkins.store') }}" class="row g-3 align-items-end">
                            @csrf
                            <div class="col-md-5">
                                <label for="employee_id" class="form-label">Mã nhân viên</label>
                                <input id="employee_id" class="form-control form-control-lg" name="employee_id" value="{{ old('employee_id') }}" placeholder="Nhập mã nhân viên" autocomplete="off" required>
                            </div>
                            <div class="col-md-3">
                                <label for="checkin_meal_type" class="form-label">Ca ăn</label>
                                <select id="checkin_meal_type" class="form-select form-select-lg" name="meal_type" required>
                                    <option value="lunch" @selected(old('meal_type') === 'lunch')>Bữa trưa</option>
                                    <option value="dinner" @selected(old('meal_type') === 'dinner')>Bữa tối</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <button class="btn btn-success btn-lg w-100" type="submit"><i class="bi bi-check2-circle me-1"></i>Ghi nhận check-in</button>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" id="force_walkin" type="checkbox" name="force_walkin" value="1" @checked(old('force_walkin'))>
                                    <label class="form-check-label" for="force_walkin">Xác nhận suất phát sinh (chưa có đăng ký)</label>
                                </div>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card kitchen-attendance-card" id="today-attendance">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <div><i class="bi bi-list-check me-2"></i>Danh sách suất ăn hôm nay</div>
                        <span class="badge text-bg-primary">{{ $todayMeals->count() }} suất</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Nhân viên</th><th>Mã</th><th>Ca ăn</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                            <tbody>
                                @forelse ($todayMeals as $meal)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $meal->user?->employeeProfile?->full_name ?: $meal->user?->name ?: $meal->user?->email }}</div>
                                            <div class="small text-muted">{{ $meal->user?->email }}</div>
                                        </td>
                                        <td>{{ $meal->user?->employeeProfile?->student_id_no ?: $meal->user?->employeeProfile?->registration_no ?: '—' }}</td>
                                        <td>{{ $mealTypeLabels[$meal->meal_type] ?? $meal->meal_type }}</td>
                                        <td><span class="badge {{ $mealStatusClasses[$meal->status] ?? 'text-bg-secondary' }}">{{ $mealStatusLabels[$meal->status] ?? $meal->status }}</span></td>
                                        <td class="text-end">
                                            @if ($meal->status === 'checked_in')
                                                <form method="POST" action="{{ route('kitchen.checkins.undo', $meal) }}" onsubmit="return confirm('Hoàn tác check-in của nhân viên này?')">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-arrow-counterclockwise me-1"></i>Hoàn tác</button>
                                                </form>
                                            @else
                                                <span class="text-muted small">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-4">Chưa có suất ăn nào được đăng ký hôm nay.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            <aside class="col-xl-5">
                <section class="card kitchen-today-stats mb-4" id="kitchen-today-stats">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-bar-chart-line me-2"></i>Thống kê hôm nay</span>
                        <span class="small text-muted">{{ today()->format('d/m/Y') }}</span>
                    </div>
                    <div class="card-body">
                        <div class="kitchen-stat-grid">
                            @foreach ([
                                ['label' => 'Đăng ký', 'value' => $mealStats['registered'], 'icon' => 'bi-people', 'color' => 'primary'],
                                ['label' => 'Đã check-in', 'value' => $mealStats['checkedIn'], 'icon' => 'bi-person-check', 'color' => 'success'],
                                ['label' => 'Chờ check-in', 'value' => $mealStats['pending'], 'icon' => 'bi-hourglass-split', 'color' => 'warning'],
                                ['label' => 'No-show', 'value' => $mealStats['noShow'], 'icon' => 'bi-person-x', 'color' => 'danger'],
                            ] as $stat)
                                <div class="kitchen-stat-item kitchen-stat-{{ $stat['color'] }}">
                                    <span class="kitchen-stat-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                                    <span><small>{{ $stat['label'] }}</small><strong>{{ $stat['value'] }}</strong></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                <section class="card mb-4" id="kitchen-menu">
                    <div class="card-header"><i class="bi bi-journal-plus me-2"></i>Tạo / cập nhật thực đơn</div>
                    <div class="card-body">
                        <form method="POST" action="{{ route('kitchen.menus.store') }}" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label for="menu_date" class="form-label">Ngày áp dụng</label>
                                <input id="menu_date" class="form-control" type="date" name="menu_date" min="{{ today()->toDateString() }}" value="{{ old('menu_date') }}" required>
                            </div>
                            <div class="col-12">
                                <label for="breakfast" class="form-label">Bữa sáng</label>
                                <textarea id="breakfast" class="form-control" name="breakfast" rows="2">{{ old('breakfast') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label for="lunch" class="form-label">Bữa trưa</label>
                                <textarea id="lunch" class="form-control" name="lunch" rows="2">{{ old('lunch') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label for="dinner" class="form-label">Bữa tối</label>
                                <textarea id="dinner" class="form-control" name="dinner" rows="2">{{ old('dinner') }}</textarea>
                            </div>
                            <div class="col-12">
                                <label for="kitchen_notes" class="form-label">Ghi chú bếp</label>
                                <textarea id="kitchen_notes" class="form-control" name="kitchen_notes" rows="2">{{ old('kitchen_notes') }}</textarea>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-save me-1"></i>Lưu bản nháp</button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card mb-4" id="kitchen-noshow">
                    <div class="card-header"><i class="bi bi-person-x me-2"></i>Đánh dấu không đến</div>
                    <div class="card-body">
                        <p class="small text-muted">Chỉ đánh dấu sau khi kết thúc ca ăn và kiểm tra danh sách thực tế.</p>
                        <form method="POST" action="{{ route('kitchen.no-shows.store') }}" class="row g-3 align-items-end">
                            @csrf
                            <div class="col-md-6">
                                <label for="no_show_date" class="form-label">Ngày</label>
                                <input id="no_show_date" class="form-control" type="date" name="date" max="{{ today()->toDateString() }}" value="{{ old('date', today()->toDateString()) }}" required>
                            </div>
                            <div class="col-md-6">
                                <label for="no_show_meal_type" class="form-label">Bữa ăn</label>
                                <select id="no_show_meal_type" class="form-select" name="meal_type" required>
                                    <option value="lunch">Bữa trưa</option>
                                    <option value="dinner">Bữa tối</option>
                                    <option value="all">Tất cả</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <button class="btn btn-outline-danger w-100" type="submit"><i class="bi bi-person-x me-1"></i>Đánh dấu no-show</button>
                            </div>
                        </form>
                    </div>
                </section>

                <section class="card kitchen-menu-list" id="recent-kitchen-menus">
                    <div class="card-header"><i class="bi bi-journals me-2"></i>Thực đơn gần đây</div>
                    <div class="list-group list-group-flush">
                        @forelse ($menus as $menu)
                            <article class="list-group-item">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                    <div class="fw-semibold">{{ $menu->menu_date->format('d/m/Y') }}</div>
                                    <span class="badge text-bg-light">{{ $menuStatusLabels[$menu->approval_status] ?? $menu->approval_status }}</span>
                                </div>
                                <div class="small text-muted">
                                    <div><strong>Sáng:</strong> {{ $menu->breakfast ?: 'Chưa cập nhật' }}</div>
                                    <div><strong>Trưa:</strong> {{ $menu->lunch ?: 'Chưa cập nhật' }}</div>
                                    <div><strong>Tối:</strong> {{ $menu->dinner ?: 'Chưa cập nhật' }}</div>
                                </div>
                                @if (in_array($menu->approval_status, ['draft', 'rejected']))
                                    <form method="POST" action="{{ route('kitchen.menus.submit', $menu->menu_date->toDateString()) }}" class="mt-3">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-send me-1"></i>Gửi duyệt</button>
                                    </form>
                                @endif
                            </article>
                        @empty
                            <div class="list-group-item text-center text-muted py-4">Chưa có thực đơn.</div>
                        @endforelse
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

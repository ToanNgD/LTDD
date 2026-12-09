@extends('layouts.app')

@section('title', 'Tài khoản | QLBA CPC1')

@section('content')
    @php
        $roleLabels = ['admin' => 'Quản trị viên', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Nhân viên bếp', 'student' => 'Nhân viên'];
    @endphp

    <div class="admin-page">
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-people me-1"></i>Quản lý người dùng</span>
                <h1 class="admin-page-title">Tài khoản nhân viên</h1>
                <p class="admin-page-subtitle">Tạo tài khoản, duyệt đăng ký và quản lý quyền truy cập hệ thống.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-person-lines-fill"></i><span>{{ number_format($users->total()) }} tài khoản</span></div>
        </header>

        <section class="card admin-panel-card admin-form-panel mb-4">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-person-plus"></i></span><span><strong>Tạo tài khoản mới</strong><small>Thông tin đăng nhập và hồ sơ nhân viên</small></span></div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.users.store') }}" class="row g-3">
                    @csrf
                    <div class="col-md-6 col-xl-4">
                        <label for="full_name" class="form-label">Họ và tên</label>
                        <input id="full_name" class="form-control" name="full_name" value="{{ old('full_name') }}" autocomplete="name" required>
                    </div>
                    <div class="col-md-6 col-xl-4">
                        <label for="email" class="form-label">Email đăng nhập</label>
                        <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                    </div>
                    <div class="col-md-6 col-xl-4">
                        <label for="employee_id" class="form-label">Mã nhân viên</label>
                        <input id="employee_id" class="form-control" name="employee_id" value="{{ old('employee_id') }}" required>
                    </div>
                    <div class="col-md-6 col-xl-4">
                        <label for="user_role" class="form-label">Vai trò</label>
                        <select id="user_role" class="form-select" name="role" required>
                            <option value="employee" @selected(old('role', 'employee') === 'employee')>Nhân viên</option>
                            <option value="kitchen_staff" @selected(old('role') === 'kitchen_staff')>Nhân viên bếp</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-xl-4">
                        <label for="password" class="form-label">Mật khẩu khởi tạo</label>
                        <input id="password" class="form-control" type="password" name="password" minlength="8" autocomplete="new-password" required>
                    </div>
                    <div class="col-md-6 col-xl-4">
                        <label for="department" class="form-label">Phòng ban</label>
                        <input id="department" class="form-control" name="department" value="{{ old('department') }}">
                    </div>
                    <div class="col-md-6">
                        <label for="phone" class="form-label">Số điện thoại</label>
                        <input id="phone" class="form-control" name="phone" value="{{ old('phone') }}" autocomplete="tel">
                    </div>
                    <div class="col-md-6 d-flex align-items-end justify-content-md-end">
                        <button class="btn btn-primary px-4" type="submit"><i class="bi bi-person-add me-1"></i>Tạo tài khoản</button>
                    </div>
                </form>
            </div>
        </section>

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-card-list"></i></span><span><strong>Danh sách quản lý nhân viên</strong><small>{{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} trên {{ number_format($users->total()) }} tài khoản</small></span></div>
            </div>
            <div class="admin-user-filters">
                <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-end">
                    <div class="col-lg-5">
                        <label for="user_search" class="form-label">Tìm nhân viên</label>
                        <input id="user_search" class="form-control" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Tên, email hoặc mã nhân viên">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="user_role_filter" class="form-label">Vai trò</label>
                        <select id="user_role_filter" class="form-select" name="role">
                            <option value="all" @selected(($filters['role'] ?? 'all') === 'all')>Tất cả vai trò</option>
                            <option value="employee" @selected(($filters['role'] ?? '') === 'employee')>Nhân viên</option>
                            <option value="student" @selected(($filters['role'] ?? '') === 'student')>Nhân viên (tài khoản cũ)</option>
                            <option value="kitchen_staff" @selected(($filters['role'] ?? '') === 'kitchen_staff')>Nhân viên bếp</option>
                            <option value="admin" @selected(($filters['role'] ?? '') === 'admin')>Quản trị viên</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="user_status_filter" class="form-label">Trạng thái</label>
                        <select id="user_status_filter" class="form-select" name="status">
                            <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>Tất cả</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Đang hoạt động</option>
                            <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Chờ duyệt</option>
                            <option value="blocked" @selected(($filters['status'] ?? '') === 'blocked')>Đã khóa</option>
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex gap-2">
                        <button class="btn btn-primary flex-grow-1" type="submit"><i class="bi bi-search me-1"></i>Lọc</button>
                        <a class="btn btn-outline-secondary" href="{{ route('admin.users.index') }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead><tr><th>Nhân viên</th><th>Mã nhân viên</th><th>Vai trò</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                    <tbody>
                        @forelse ($users as $user)
                            @php
                                $statusLabel = $user->is_blocked ? 'Đã khóa' : ($user->is_approved ? 'Đang hoạt động' : 'Chờ duyệt');
                                $statusClass = $user->is_blocked ? 'text-bg-danger' : ($user->is_approved ? 'text-bg-success' : 'text-bg-warning');
                            @endphp
                            <tr>
                                <td>
                                    <div class="admin-user-cell">
                                        <span class="admin-user-avatar"><i class="bi bi-person"></i></span>
                                        <span><strong>{{ $user->name ?: $user->email }}</strong><small>{{ $user->email }}</small></span>
                                    </div>
                                </td>
                                <td>{{ $user->employeeProfile?->student_id_no ?: '—' }}</td>
                                <td><span class="admin-role-badge">{{ $roleLabels[$user->role] ?? $user->role }}</span></td>
                                <td><span class="badge rounded-pill {{ $statusClass }}">{{ $statusLabel }}</span></td>
                                <td>
                                    <div class="admin-row-actions justify-content-end">
                                        @if (! $user->is_approved)
                                            <form method="POST" action="{{ route('admin.users.approve', $user) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2 me-1"></i>Duyệt</button>
                                            </form>
                                        @endif
                                        @if (! $user->hasRole('admin') && ! auth()->user()->is($user))
                                            <form method="POST" action="{{ route('admin.users.toggle-block', $user) }}" onsubmit="return confirm('{{ $user->is_blocked ? 'Mở khóa' : 'Khóa' }} tài khoản này?')">
                                                @csrf
                                                <button class="btn btn-sm {{ $user->is_blocked ? 'btn-outline-success' : 'btn-outline-danger' }}" type="submit">
                                                    <i class="bi {{ $user->is_blocked ? 'bi-unlock' : 'bi-lock' }} me-1"></i>{{ $user->is_blocked ? 'Mở khóa' : 'Khóa' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ($user->is_approved && ! $user->is_blocked && ($user->hasRole('admin') || auth()->user()->is($user)))
                                            <span class="small text-muted">Không cần thao tác</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="admin-empty-cell"><i class="bi bi-person-slash"></i><span>Không tìm thấy tài khoản phù hợp.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $users->links() }}</div>
        </section>
    </div>
@endsection

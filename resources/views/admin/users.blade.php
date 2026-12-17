@extends('layouts.app')

@section('title', 'Tài khoản | QLBA CPC1')

@section('content')
    @php
        $roleLabels = ['admin' => 'Quản trị viên', 'admin_limited' => 'Admin', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Nhân viên bếp'];
    @endphp

    <div class="admin-page" data-list-filter>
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
                <div><span class="admin-panel-icon"><i class="bi bi-person-plus"></i></span><span><strong>Tạo tài khoản mới</strong></span></div>
                <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#create-user-modal">
                    <i class="bi bi-person-add me-1"></i>Tạo tài khoản
                </button>
            </div>
        </section>

        <section class="card admin-panel-card mb-4">
            <div class="card-body">
                <form method="POST" action="{{ route('admin.departments.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-8">
                        <label for="department_name" class="form-label">Thêm phòng ban</label>
                        <input id="department_name" class="form-control" name="department_name" maxlength="120" placeholder="Nhập tên phòng ban" required>
                    </div>
                    <div class="col-md-4"><button class="btn btn-outline-primary" type="submit">Thêm phòng ban</button></div>
                </form>
            </div>
        </section>

        <div class="modal fade" id="create-user-modal" tabindex="-1" aria-labelledby="create-user-title" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.users.store') }}" class="row g-3">
                    @csrf
                        <div class="modal-header">
                            <h2 class="modal-title fs-5" id="create-user-title">Tạo tài khoản mới</h2>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body row g-3">
                            <div class="col-md-6">
                                <label for="full_name" class="form-label">Họ và tên</label>
                                <input id="full_name" class="form-control" name="full_name" value="{{ old('full_name') }}" autocomplete="name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label">Email đăng nhập</label>
                                <input id="email" class="form-control" type="email" name="email" value="{{ old('email') }}" autocomplete="email" required>
                            </div>
                            <div class="col-md-6">
                                <label for="user_role" class="form-label">Vai trò</label>
                                <select id="user_role" class="form-select" name="role" required>
                                    <option value="employee" @selected(old('role', 'employee') === 'employee')>Nhân viên</option>
                                    <option value="kitchen_staff" @selected(old('role') === 'kitchen_staff')>Nhân viên bếp</option>
                                    <option value="admin_limited" @selected(old('role') === 'admin_limited')>Admin</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="password" class="form-label">Mật khẩu khởi tạo</label>
                                <input id="password" class="form-control" type="password" name="password" minlength="8" autocomplete="new-password" required>
                            </div>
                            <div class="col-md-6">
                                <label for="department" class="form-label">Phòng ban</label>
                                <select id="department" class="form-select" name="department_id" required>
                                    <option value="">Chọn phòng ban</option>
                                    @foreach ($departments as $department)
                                        <option value="{{ $department->id }}" @selected((string) old('department_id') === (string) $department->id)>{{ $department->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Số điện thoại</label>
                                <input id="phone" class="form-control" name="phone" value="{{ old('phone') }}" autocomplete="tel">
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                            <button class="btn btn-primary px-4" type="submit"><i class="bi bi-person-add me-1"></i>Tạo tài khoản</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-card-list"></i></span><span><strong>Danh sách quản lý nhân viên</strong><small>{{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} trên {{ number_format($users->total()) }} tài khoản</small></span></div>
            </div>
            <div class="admin-user-filters">
                <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-end">
                    <div class="col-lg-5">
                        <label for="user_search" class="form-label">Tìm nhân viên</label>
                        <input id="user_search" class="form-control" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Tên, email hoặc mã nhân viên" data-filter-control="search">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="user_role_filter" class="form-label">Vai trò</label>
                        <select id="user_role_filter" class="form-select" name="role" data-filter-control="role">
                            <option value="all" @selected(($filters['role'] ?? 'all') === 'all')>Tất cả vai trò</option>
                            <option value="employee" @selected(($filters['role'] ?? '') === 'employee')>Nhân viên</option>
                            <option value="kitchen_staff" @selected(($filters['role'] ?? '') === 'kitchen_staff')>Nhân viên bếp</option>
                            <option value="admin_limited" @selected(($filters['role'] ?? '') === 'admin_limited')>Admin</option>
                            <option value="admin" @selected(($filters['role'] ?? '') === 'admin')>Quản trị viên</option>
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="user_status_filter" class="form-label">Trạng thái</label>
                        <select id="user_status_filter" class="form-select" name="status" data-filter-control="status">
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
                                $statusLabel = match ($user->status) { 'locked' => 'Đã khóa', 'pending' => 'Chờ duyệt', default => 'Đang hoạt động' };
                                $statusClass = match ($user->status) { 'locked' => 'text-bg-danger', 'pending' => 'text-bg-warning', default => 'text-bg-success' };
                            @endphp
                            <tr data-filter-item data-filter-role="{{ $user->role }}" data-filter-status="{{ $user->status === 'locked' ? 'blocked' : $user->status }}">
                                <td>
                                    <div class="admin-user-cell">
                                        <span class="admin-user-avatar"><i class="bi bi-person"></i></span>
                                        <span><strong>{{ $user->full_name ?: $user->email }}</strong><small>{{ $user->email }}</small></span>
                                    </div>
                                </td>
                                <td>{{ $user->employee_code ?: '—' }}</td>
                                <td><span class="admin-role-badge">{{ $roleLabels[$user->role] ?? $user->role }}</span></td>
                                <td><span class="badge rounded-pill {{ $statusClass }}">{{ $statusLabel }}</span></td>
                                <td>
                                    <div class="admin-row-actions justify-content-end">
                                        @if ($user->status === 'pending')
                                            <form method="POST" action="{{ route('admin.users.approve', $user) }}">
                                                @csrf
                                                <button class="btn btn-sm btn-success" type="submit"><i class="bi bi-check2 me-1"></i>Duyệt</button>
                                            </form>
                                        @endif
                                        @if (! $user->hasRole('admin') && ! auth()->user()->is($user))
                                            <form method="POST" action="{{ route('admin.users.toggle-block', $user) }}" onsubmit="return confirm('{{ $user->isLocked() ? 'Mở khóa' : 'Khóa' }} tài khoản này?')">
                                                @csrf
                                                <button class="btn btn-sm {{ $user->isLocked() ? 'btn-outline-success' : 'btn-outline-danger' }}" type="submit">
                                                    <i class="bi {{ $user->isLocked() ? 'bi-unlock' : 'bi-lock' }} me-1"></i>{{ $user->isLocked() ? 'Mở khóa' : 'Khóa' }}
                                                </button>
                                            </form>
                                        @endif
                                        @if ($user->status === 'active' && ($user->hasRole('admin') || auth()->user()->is($user)))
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
            <div class="admin-user-pagination">{{ $users->links('pagination::bootstrap-5') }}</div>
        </section>
    </div>
@endsection

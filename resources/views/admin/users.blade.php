@extends('layouts.app')

@section('title', 'Tài khoản | QLBA CPC1')

@section('content')
    @php
        $roleLabels = ['admin' => 'Admin + Nhân viên', 'admin_limited' => 'Admin (giới hạn)', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Bếp + Nhân viên'];
        $assignableRoles = \App\Models\User::ASSIGNABLE_ROLES;
        $isFullAdmin = auth()->user()->hasRole('admin');
    @endphp

    <div class="admin-page" data-list-filter>
        @include('layouts.partials.page-tabs', ['set' => 'user-admin'])
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-people me-1"></i>Quản lý người dùng</span>
                <h1 class="admin-page-title">Quản lý tài khoản</h1>
                <p class="admin-page-subtitle">Admin tạo tài khoản (Chờ phân quyền) → chọn vai trò để kích hoạt và gửi mật khẩu ban đầu hiệu lực 24 giờ tới email cá nhân. Không có tự đăng ký.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-person-lines-fill"></i><span>{{ number_format($users->total()) }} tài khoản</span></div>
        </header>

        <section class="card admin-panel-card admin-form-panel mb-4">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-person-plus"></i></span><span><strong>Tạo tài khoản mới</strong><small>Hệ thống tự sinh mã nhân viên và email doanh nghiệp</small></span></div>
                <div class="d-flex gap-2">
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#create-user-modal">
                        <i class="bi bi-person-add me-1"></i>Tạo tài khoản
                    </button>
                </div>
            </div>
        </section>

        <div class="modal fade" id="create-user-modal" tabindex="-1" aria-labelledby="create-user-title" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.users.store') }}">
                        @csrf
                        <input type="hidden" name="_form" value="create-user">
                        <div class="modal-header">
                            <h2 class="modal-title fs-5" id="create-user-title">Tạo tài khoản mới</h2>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body row g-3">
                            <div class="col-md-6">
                                <label for="full_name" class="form-label">Họ và tên</label>
                                <input id="full_name" class="form-control" name="full_name" value="{{ old('full_name') }}" maxlength="150" autocomplete="off" required>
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
                                <label for="personal_email" class="form-label">Email cá nhân</label>
                                <input id="personal_email" class="form-control" type="email" name="personal_email" value="{{ old('personal_email') }}" maxlength="150" autocomplete="off" placeholder="VD: ten.nhanvien@gmail.com" data-not-domain="{{ $corporateDomain }}" required>
                                <div class="form-text">Nhận thông tin tài khoản và mã OTP; phải khác email doanh nghiệp {{ '@'.$corporateDomain }}.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label">Số điện thoại <span class="text-muted fw-normal">(không bắt buộc)</span></label>
                                <input id="phone" class="form-control" name="phone" value="{{ old('phone') }}" inputmode="numeric" pattern="0[0-9]{9,10}" placeholder="10–11 chữ số, bắt đầu bằng 0" data-pattern-message="Số điện thoại phải bắt đầu bằng 0 và có 10–11 chữ số.">
                                <div class="form-text">Có thể bổ sung hoặc sửa sau khi tạo tài khoản.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="job_title" class="form-label">Vị trí công việc</label>
                                <select id="job_title" class="form-select" name="job_title" required>
                                    <option value="">Chọn vị trí công việc</option>
                                    @foreach ($jobTitles as $jobTitle)<option value="{{ $jobTitle }}" @selected(old('job_title') === $jobTitle)>{{ $jobTitle }}</option>@endforeach
                                </select>
                                <div class="form-text">Chức danh hiển thị trong danh sách tài khoản (UC-2.7).</div>
                            </div>
                            <div class="col-12 small text-muted">Không nhập mã nhân viên. Sau khi lưu, tài khoản ở trạng thái Chờ phân quyền và chưa thể đăng nhập.</div>
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                            <button class="btn btn-primary px-4" type="submit"><i class="bi bi-person-add me-1"></i>Lưu và phân quyền</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @if ($assignUser)
            <div class="modal fade" id="assign-role-modal" tabindex="-1" aria-labelledby="assign-role-title" aria-hidden="true" data-auto-open>
                <div class="modal-dialog">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('admin.users.activate', $assignUser) }}">
                            @csrf
                            <div class="modal-header">
                                <h2 class="modal-title fs-5" id="assign-role-title">Phân quyền tài khoản {{ $assignUser->employee_code }}</h2>
                                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                            </div>
                            <div class="modal-body">
                                <p class="small mb-2">{{ $assignUser->full_name }} · {{ $assignUser->email }} · gửi tới {{ $assignUser->personal_email }}</p>
                                @foreach ($assignableRoles as $value => $label)
                                    @continue($value === 'admin' && ! $isFullAdmin)
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="role" value="{{ $value }}" id="assign-role-{{ $value }}" @checked($value === 'employee') required>
                                        <label class="form-check-label" for="assign-role-{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                                <p class="small text-muted mt-2 mb-0">Khi xác nhận, hệ thống kích hoạt tài khoản, sinh mật khẩu ban đầu 6 ký tự (hiệu lực 24 giờ) và gửi email cấp tài khoản.</p>
                            </div>
                            <div class="modal-footer">
                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Để sau</button>
                                <button class="btn btn-success" type="submit">Xác nhận và kích hoạt</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <section class="card admin-panel-card">
            <div class="card-header admin-panel-heading">
                <div><span class="admin-panel-icon"><i class="bi bi-card-list"></i></span><span><strong>Danh sách tài khoản</strong><small>{{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }} trên {{ number_format($users->total()) }} tài khoản</small></span></div>
            </div>
            <div class="admin-user-filters">
                <form method="GET" action="{{ route('admin.users.index') }}" class="row g-2 align-items-end">
                    <div class="col-lg-3">
                        <label for="user_search" class="form-label">Tìm kiếm</label>
                        <input id="user_search" class="form-control" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Mã NV, họ tên hoặc email">
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <label for="user_department_filter" class="form-label">Phòng ban</label>
                        <select id="user_department_filter" class="form-select" name="department_id">
                            <option value="">Tất cả phòng ban</option>
                            @foreach ($departments as $department)
                                <option value="{{ $department->id }}" @selected((string) ($filters['department_id'] ?? '') === (string) $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="user_role_filter" class="form-label">Vai trò</label>
                        <select id="user_role_filter" class="form-select" name="role">
                            <option value="all" @selected(($filters['role'] ?? 'all') === 'all')>Tất cả vai trò</option>
                            @foreach ($roleLabels as $value => $label)
                                <option value="{{ $value }}" @selected(($filters['role'] ?? '') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6 col-lg-2">
                        <label for="user_status_filter" class="form-label">Trạng thái</label>
                        <select id="user_status_filter" class="form-select" name="status">
                            <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>Tất cả</option>
                            <option value="active" @selected(($filters['status'] ?? '') === 'active')>Hoạt động</option>
                            <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Chờ phân quyền</option>
                            <option value="blocked" @selected(($filters['status'] ?? '') === 'blocked')>Bị khóa</option>
                        </select>
                    </div>
                    <div class="col-lg-2 d-flex gap-2">
                        <button class="btn btn-primary flex-grow-1" type="submit"><i class="bi bi-search me-1"></i>Tìm kiếm</button>
                        <a class="btn btn-outline-secondary" href="{{ route('admin.users.index') }}" aria-label="Đặt lại bộ lọc" title="Đặt lại bộ lọc"><i class="bi bi-x-lg"></i></a>
                    </div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead><tr><th>Nhân viên</th><th>Mã NV</th><th>Phòng ban / vị trí</th><th>Vai trò</th><th>Trạng thái</th><th class="text-end">Thao tác</th></tr></thead>
                    <tbody>
                        @forelse ($users as $user)
                            @php
                                $statusLabel = match ($user->status) { 'locked' => 'Bị khóa', 'pending' => 'Chờ phân quyền', default => 'Hoạt động' };
                                $statusClass = match ($user->status) { 'locked' => 'text-bg-danger', 'pending' => 'text-bg-warning', default => 'text-bg-success' };
                                $canManage = $isFullAdmin || ! $user->hasRole('admin', 'admin_limited');
                            @endphp
                            <tr>
                                <td>
                                    <div class="admin-user-cell">
                                        <span class="admin-user-avatar"><i class="bi bi-person"></i></span>
                                        <span><strong>{{ $user->full_name ?: $user->email }}</strong><small>{{ $user->email }}</small>@if ($user->personal_email)<small class="d-block text-muted">Cá nhân: {{ $user->personal_email }}</small>@endif</span>
                                    </div>
                                </td>
                                <td>{{ $user->employee_code ?: '—' }}</td>
                                <td>{{ $user->department?->name ?: '—' }}<small class="d-block text-muted">{{ $user->job_title ?: 'Chưa có vị trí' }}</small></td>
                                <td><span class="admin-role-badge">{{ $roleLabels[$user->role] ?? $user->role }}</span></td>
                                <td>
                                    <span class="badge rounded-pill {{ $statusClass }}">{{ $statusLabel }}</span>
                                    @if ($user->usesInitialPassword())<small class="d-block text-muted">Mật khẩu ban đầu hết hạn {{ $user->initial_password_expires_at?->format('H:i d/m') }}</small>@endif
                                </td>
                                <td>
                                    <div class="admin-row-actions justify-content-end flex-wrap">
                                        @if ($user->status === 'pending')
                                            <a class="btn btn-sm btn-success" href="{{ route('admin.users.index', ['assign' => $user->id]) }}"><i class="bi bi-person-check me-1"></i>Phân quyền & kích hoạt</a>
                                        @endif
                                        @if ($canManage)
                                            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#edit-user-{{ $user->id }}"><i class="bi bi-pencil me-1"></i>Chi tiết / cập nhật</button>
                                        @endif
                                        @if ($canManage && ! auth()->user()->is($user) && $user->status !== 'pending')
                                            <form method="POST" action="{{ route('admin.users.toggle-block', $user) }}" onsubmit="return confirm('{{ $user->isLocked() ? 'Mở khóa tài khoản này? Suất, mã QR và yêu cầu đã hủy không được khôi phục.' : 'Khóa tài khoản này? Phiên đăng nhập bị thu hồi, suất chưa nhận và yêu cầu nhượng/chờ liên quan bị hủy.' }}')">
                                                @csrf
                                                <button class="btn btn-sm {{ $user->isLocked() ? 'btn-outline-success' : 'btn-outline-danger' }}" type="submit">
                                                    <i class="bi {{ $user->isLocked() ? 'bi-unlock' : 'bi-lock' }} me-1"></i>{{ $user->isLocked() ? 'Mở khóa' : 'Khóa' }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    @if ($canManage)
                                        <div class="modal fade" id="edit-user-{{ $user->id }}" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-lg"><div class="modal-content">
                                                <form method="POST" action="{{ route('admin.users.update', $user) }}" onsubmit="return confirm('Lưu thay đổi thông tin nhân sự/phân quyền của {{ $user->employee_code }}?')">
                                                    @csrf
                                                    @method('PUT')
                                                    <input type="hidden" name="_form" value="edit-user-{{ $user->id }}">
                                                    @php($editOld = fn (string $field, $current) => old('_form') === 'edit-user-'.$user->id ? old($field, $current) : $current)
                                                    <div class="modal-header"><h2 class="modal-title fs-5">Tài khoản {{ $user->employee_code }}</h2><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button></div>
                                                    <div class="modal-body row g-3">
                                                        <div class="col-md-6"><span class="form-label d-block">Mã nhân viên</span><div class="form-control-plaintext readonly-value">{{ $user->employee_code }}</div></div>
                                                        <div class="col-md-6"><span class="form-label d-block">Email doanh nghiệp</span><div class="form-control-plaintext readonly-value">{{ $user->email }}</div></div>
                                                        <div class="col-md-6"><label class="form-label" for="edit-name-{{ $user->id }}">Họ tên</label><input class="form-control" id="edit-name-{{ $user->id }}" name="full_name" value="{{ $editOld('full_name', $user->full_name) }}" maxlength="150" required></div>
                                                        <div class="col-md-6">
                                                            <label class="form-label" for="edit-job-{{ $user->id }}">Vị trí công việc</label>
                                                            <select class="form-select" id="edit-job-{{ $user->id }}" name="job_title" required>
                                                                <option value="">Chọn vị trí công việc</option>
                                                                {{-- Tài khoản cũ có vị trí ngoài danh sách: giữ được giá trị cũ. --}}
                                                                @if ($user->job_title && ! in_array($user->job_title, $jobTitles, true))
                                                                    <option value="{{ $user->job_title }}" @selected($editOld('job_title', $user->job_title) === $user->job_title)>{{ $user->job_title }} (giá trị cũ)</option>
                                                                @endif
                                                                @foreach ($jobTitles as $jobTitle)
                                                                    <option value="{{ $jobTitle }}" @selected($editOld('job_title', $user->job_title) === $jobTitle)>{{ $jobTitle }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label" for="edit-dept-{{ $user->id }}">Phòng ban</label>
                                                            <select class="form-select" id="edit-dept-{{ $user->id }}" name="department_id" required>
                                                                @foreach ($departments as $department)
                                                                    <option value="{{ $department->id }}" @selected((string) $editOld('department_id', $user->department_id) === (string) $department->id)>{{ $department->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <label class="form-label" for="edit-role-{{ $user->id }}">Vai trò phân quyền</label>
                                                            <select class="form-select" id="edit-role-{{ $user->id }}" name="role" required @disabled($user->status === 'pending')>
                                                                @if ($user->role === 'admin_limited')
                                                                    <option value="admin_limited" selected>Admin (giới hạn) – giữ nguyên</option>
                                                                @endif
                                                                @foreach ($assignableRoles as $value => $label)
                                                                    @continue($value === 'admin' && ! $isFullAdmin)
                                                                    <option value="{{ $value }}" @selected($editOld('role', $user->role) === $value)>{{ $label }}</option>
                                                                @endforeach
                                                            </select>
                                                            @if ($user->status === 'pending')<input type="hidden" name="role" value="employee"><div class="form-text">Chọn vai trò khi kích hoạt.</div>@endif
                                                        </div>
                                                        <div class="col-md-6"><label class="form-label" for="edit-phone-{{ $user->id }}">Số điện thoại <span class="text-muted fw-normal">(không bắt buộc)</span></label><input class="form-control" id="edit-phone-{{ $user->id }}" name="phone" value="{{ $editOld('phone', $user->phone) }}" inputmode="numeric" pattern="0[0-9]{9,10}" data-pattern-message="Số điện thoại phải bắt đầu bằng 0 và có 10–11 chữ số."></div>
                                                        <div class="col-md-6"><label class="form-label" for="edit-personal-{{ $user->id }}">Email cá nhân (nhận OTP)</label><input class="form-control" type="email" id="edit-personal-{{ $user->id }}" name="personal_email" value="{{ $editOld('personal_email', $user->personal_email) }}" maxlength="150" data-not-domain="{{ $corporateDomain }}"><div class="form-text">Phải khác email doanh nghiệp. Chỉ đổi sau khi đã xác minh với nhân viên.</div></div>
                                                        <div class="col-12 small text-muted">Hệ thống luôn giữ ít nhất một Admin đang hoạt động; mọi thay đổi được ghi nhật ký (giá trị cũ và mới).</div>
                                                    </div>
                                                    <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button><button class="btn btn-primary" type="submit">Lưu thay đổi</button></div>
                                                </form>
                                            </div></div>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="admin-empty-cell"><i class="bi bi-person-slash"></i><span>Không tìm thấy tài khoản phù hợp.</span></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $users->links('pagination::bootstrap-5') }}</div>
        </section>
    </div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const modal = document.querySelector('[data-auto-open]');
        if (modal) bootstrap.Modal.getOrCreateInstance(modal).show();
    });
</script>
@endpush

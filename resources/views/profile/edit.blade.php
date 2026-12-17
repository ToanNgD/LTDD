@extends('layouts.app')

@section('title', 'Hồ sơ cá nhân | QLBA CPC1')

@section('content')
    @php
        $displayName = $user->full_name ?: $user->email;
        $roleLabels = [
            'admin' => 'Admin + Nhân viên',
            'admin_limited' => 'Admin (giới hạn) + Nhân viên',
            'kitchen_staff' => 'Bếp + Nhân viên',
            'employee' => 'Nhân viên',
            'student' => 'Nhân viên',
        ];
        $isKitchen = $user->hasRole('kitchen_staff');
    @endphp

    <div class="portal-page {{ $isKitchen ? 'portal-page--kitchen' : '' }}">
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    @if ($user->avatar_path)
                        <img src="{{ Storage::disk('public')->url($user->avatar_path) }}" alt="{{ $displayName }}">
                    @else
                        <i class="bi bi-person-circle"></i>
                    @endif
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-person-gear me-1"></i>Tài khoản cá nhân</span>
                    <h1 class="portal-title">Hồ sơ cá nhân</h1>
                    <div class="portal-meta-chips">
                        <span><i class="bi bi-envelope"></i>{{ $user->email }}</span>
                        <span><i class="bi bi-shield-check"></i>{{ $roleLabels[$user->role] ?? $user->role }}</span>
                        @if ($user->employee_code)
                            <span><i class="bi bi-person-badge"></i>{{ $user->employee_code }}</span>
                        @endif
                        @if ($user->department?->name)
                            <span><i class="bi bi-building"></i>{{ $user->department->name }}</span>
                        @endif
                    </div>
                </div>
            </div>
            <div class="portal-header-actions">
                <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">
                    <i class="bi bi-arrow-left me-1"></i>Quay lại
                </a>
            </div>
        </header>

        <div class="row justify-content-center">
            <div class="col-lg-8">
                <section class="card portal-panel">
                    <div class="card-header portal-panel-heading">
                        <div class="portal-panel-heading-title">
                            <span class="portal-panel-icon"><i class="bi bi-person-vcard"></i></span>
                            <span>
                                <strong>Thông tin chung</strong>
                                <small>Bạn được sửa họ tên, số điện thoại và ảnh. Các trường còn lại do Admin quản lý.</small>
                            </span>
                        </div>
                        <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#profile-edit-form" aria-expanded="false" aria-controls="profile-edit-form">
                            <i class="bi bi-pencil-square me-1"></i>Chỉnh sửa thông tin
                        </button>
                    </div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-4">Mã nhân viên</dt><dd class="col-sm-8">{{ $user->employee_code ?: '—' }}</dd>
                            <dt class="col-sm-4">Họ tên</dt><dd class="col-sm-8">{{ $user->full_name ?: '—' }}</dd>
                            <dt class="col-sm-4">Số điện thoại</dt><dd class="col-sm-8">{{ $user->phone ?: 'Chưa cập nhật' }}</dd>
                            <dt class="col-sm-4">Email doanh nghiệp</dt><dd class="col-sm-8">{{ $user->email }}</dd>
                            <dt class="col-sm-4">Email cá nhân</dt><dd class="col-sm-8">{{ $user->personal_email ?: 'Chưa có – liên hệ Admin' }}</dd>
                            <dt class="col-sm-4">Vị trí công việc</dt><dd class="col-sm-8">{{ $user->job_title ?: '—' }}</dd>
                            <dt class="col-sm-4">Phòng ban</dt><dd class="col-sm-8">{{ $user->department?->name ?: '—' }}</dd>
                            <dt class="col-sm-4">Vai trò</dt><dd class="col-sm-8">{{ $user->roleLabel() }}</dd>
                        </dl>
                        <div class="collapse mt-3" id="profile-edit-form">
                            <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="row g-3">
                                @csrf
                                @method('PUT')
                                <div class="col-md-6">
                                    <label class="form-label" for="full_name">Họ tên đầy đủ</label>
                                    <input class="form-control" id="full_name" name="full_name" value="{{ old('full_name', $user->full_name) }}" maxlength="150" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="phone">Số điện thoại</label>
                                    <input class="form-control" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" pattern="0[0-9]{9,10}" placeholder="10–11 chữ số, bắt đầu bằng 0">
                                </div>
                                <div class="col-12">
                                    <label class="form-label" for="photo">Ảnh hồ sơ <span class="text-muted fw-normal">(JPG, PNG, GIF · tối đa 4 MB · dùng để Bếp đối chiếu khi nhận suất)</span></label>
                                    <input class="form-control" id="photo" type="file" name="photo" accept=".jpg,.jpeg,.png,.gif">
                                </div>
                                <div class="col-12 small text-muted">Email cá nhân, mã nhân viên, email doanh nghiệp, vị trí công việc và phòng ban chỉ đọc. Nếu có sai sót, hãy liên hệ Admin.</div>
                                <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle me-1"></i>Lưu thay đổi</button>
                                    <button class="btn btn-outline-secondary" type="reset" data-bs-toggle="collapse" data-bs-target="#profile-edit-form">Hủy</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
                <section class="card portal-panel mt-3">
                    <div class="card-body d-flex flex-wrap gap-2">
                        <a class="btn btn-outline-primary" href="{{ route('password.change.show') }}"><i class="bi bi-key me-1"></i>Đổi mật khẩu</a>
                        <a class="btn btn-outline-secondary" href="{{ route('account.activity') }}"><i class="bi bi-activity me-1"></i>Nhật ký hoạt động</a>
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection

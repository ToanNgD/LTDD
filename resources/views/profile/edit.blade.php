@extends('layouts.app')

@section('title', 'Hồ sơ cá nhân | QLBA CPC1')

@section('content')
    @php
        $displayName = $user->full_name ?: $user->email;
        $roleLabels = [
            'admin' => 'Quản trị viên',
            'admin_limited' => 'Admin',
            'kitchen_staff' => 'Nhân viên bếp',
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
                            <span class="portal-panel-icon"><i class="bi bi-pencil-square"></i></span>
                            <span>
                                <strong>Cập nhật thông tin liên hệ</strong>
                                <small>Giữ số điện thoại và thông tin hồ sơ luôn chính xác</small>
                            </span>
                        </div>
                        <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#profile-edit-form" aria-expanded="false" aria-controls="profile-edit-form">
                            <i class="bi bi-pencil-square me-1"></i>Chỉnh sửa
                        </button>
                    </div>
                    <div class="card-body">
                        <p class="mb-0">Số điện thoại: {{ $user->phone ?: 'Chưa cập nhật' }}</p>
                        <div class="collapse mt-3" id="profile-edit-form">
                            <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="row g-3">
                                @csrf
                                @method('PUT')
                                <div class="col-12">
                                    <label class="form-label" for="phone">Số điện thoại</label>
                                    <input class="form-control" id="phone" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" placeholder="Nhập số điện thoại liên hệ">
                                </div>
                                    <div class="col-12">
                                        <label class="form-label" for="photo">Ảnh hồ sơ <span class="text-muted fw-normal">(JPG, PNG, GIF · tối đa 4 MB)</span></label>
                                        <input class="form-control" id="photo" type="file" name="photo" accept=".jpg,.jpeg,.png,.gif">
                                    </div>
                                <div class="col-12 d-flex flex-wrap gap-2 pt-2">
                                    <button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle me-1"></i>Lưu hồ sơ</button>
                                    <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">Quay lại bảng điều khiển</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Phân quyền | QLBA CPC1')

@section('content')
    @php
        $roleLabels = ['admin' => 'Quản trị viên (Admin + Nhân viên)', 'admin_limited' => 'Admin giới hạn (admin phụ)', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Bếp + Nhân viên'];
        $moduleLabels = [
            'users' => 'Tài khoản',
            'meals' => 'Suất ăn',
            'menu' => 'Thực đơn',
            'reports' => 'Báo cáo',
            'notices' => 'Thông báo',
        ];
        $moduleIcons = [
            'users' => 'bi-people',
            'meals' => 'bi-egg-fried',
            'menu' => 'bi-calendar2-check',
            'reports' => 'bi-bar-chart',
            'notices' => 'bi-megaphone',
        ];
        $actions = ['can_view' => 'Xem', 'can_create' => 'Tạo', 'can_edit' => 'Sửa', 'can_delete' => 'Xóa', 'can_export' => 'Xuất'];
    @endphp

    <div class="admin-page">
        @include('layouts.partials.page-tabs', ['set' => 'user-admin'])
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-shield-lock me-1"></i>Thiết lập hệ thống</span>
                <h1 class="admin-page-title">Phân quyền theo vai trò</h1>
                <p class="admin-page-subtitle">Cấu hình thao tác được phép cho từng vai trò và phân hệ.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-diagram-3"></i><span>{{ count($roles) }} vai trò</span></div>
        </header>

        <div class="alert admin-info-banner mb-4">
            <i class="bi bi-info-circle-fill"></i>
            <span>Mọi tài khoản vai trò Admin + Nhân viên, kể cả tài khoản Admin mới tạo, luôn có đầy đủ quyền như tài khoản quản trị ban đầu (đã tick sẵn, không chỉnh được). Admin giới hạn (admin phụ) mặc định không có quyền; chỉ quản trị viên được cấp hoặc thay đổi quyền cho vai trò này.</span>
        </div>

        <div class="d-flex justify-content-end mb-3">
            <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#permissions-edit-form" aria-expanded="false" aria-controls="permissions-edit-form">
                <i class="bi bi-pencil-square me-1"></i>Chỉnh sửa phân quyền
            </button>
        </div>
        <div class="collapse" id="permissions-edit-form">
            <form method="POST" action="{{ route('admin.permissions.update') }}">
                @csrf
                @method('PUT')
                @foreach ($roles as $role)
                    @php($isFullAccess = $role === \App\Services\PermissionService::FULL_ACCESS_ROLE)
                    <section class="card admin-panel-card admin-permission-panel mb-4">
                    <div class="card-header admin-panel-heading">
                        <div>
                            <span class="admin-panel-icon"><i class="bi bi-person-gear"></i></span>
                            <span><strong>{{ $roleLabels[$role] ?? $role }}</strong><small>{{ $isFullAccess ? 'Toàn quyền trên mọi phân hệ, áp dụng cho mọi tài khoản Admin + Nhân viên' : 'Quyền truy cập theo phân hệ' }}</small></span>
                        </div>
                        <span class="admin-role-badge">{{ $isFullAccess ? 'TOÀN QUYỀN' : strtoupper(str_replace('_', ' ', $role)) }}</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table admin-table admin-permission-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Phân hệ</th>
                                    @foreach ($actions as $label)
                                        <th>{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($modules as $module)
                                    @php($permission = $permissions->get($role.'.'.$module))
                                    <tr>
                                        <th scope="row">
                                            <div class="admin-module-cell">
                                                <span><i class="bi {{ $moduleIcons[$module] ?? 'bi-grid' }}"></i></span>
                                                <span>{{ $moduleLabels[$module] ?? ucfirst($module) }}</span>
                                            </div>
                                            @unless ($isFullAccess)
                                                <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][role]" value="{{ $role }}">
                                                <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][module]" value="{{ $module }}">
                                            @endunless
                                        </th>
                                        @foreach ($actions as $field => $label)
                                            <td>
                                                <div class="form-check admin-permission-check">
                                                    @if ($isFullAccess)
                                                        <input class="form-check-input" type="checkbox" checked disabled aria-label="{{ $roleLabels[$role] }} · {{ $moduleLabels[$module] ?? $module }} · {{ $label }} (toàn quyền)">
                                                    @else
                                                        <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][{{ $field }}]" value="0">
                                                        <input class="form-check-input" type="checkbox" name="permissions[{{ $role }}_{{ $module }}][{{ $field }}]" value="1" @checked($permission?->{$field} ?? false) aria-label="{{ $roleLabels[$role] ?? $role }} · {{ $moduleLabels[$module] ?? $module }} · {{ $label }}">
                                                    @endif
                                                </div>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    </section>
                @endforeach

                <div class="admin-save-bar">
                    <span class="small text-muted"><i class="bi bi-exclamation-circle me-1"></i>Thay đổi sẽ áp dụng ngay sau khi lưu.</span>
                    <button class="btn btn-primary px-4" type="submit"><i class="bi bi-floppy me-1"></i>Lưu phân quyền</button>
                </div>
            </form>
        </div>
    </div>
@endsection

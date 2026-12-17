@extends('layouts.app')

@section('title', 'Phân quyền | QLBA CPC1')

@section('content')
    @php
        $roleLabels = ['admin' => 'Quản trị viên', 'admin_limited' => 'Admin', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Nhân viên bếp'];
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
            <span>Admin phụ mặc định không có quyền. Chỉ quản trị viên thật mới được cấp hoặc thay đổi quyền cho vai trò này.</span>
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
                    <section class="card admin-panel-card admin-permission-panel mb-4">
                    <div class="card-header admin-panel-heading">
                        <div>
                            <span class="admin-panel-icon"><i class="bi bi-person-gear"></i></span>
                            <span><strong>{{ $roleLabels[$role] ?? $role }}</strong><small>Quyền truy cập theo phân hệ</small></span>
                        </div>
                        <span class="admin-role-badge">{{ strtoupper(str_replace('_', ' ', $role)) }}</span>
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
                                            <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][role]" value="{{ $role }}">
                                            <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][module]" value="{{ $module }}">
                                        </th>
                                        @foreach ($actions as $field => $label)
                                            <td>
                                                <div class="form-check admin-permission-check">
                                                    <input type="hidden" name="permissions[{{ $role }}_{{ $module }}][{{ $field }}]" value="0">
                                                    <input class="form-check-input" type="checkbox" name="permissions[{{ $role }}_{{ $module }}][{{ $field }}]" value="1" @checked($permission?->{$field} ?? false) aria-label="{{ $roleLabels[$role] ?? $role }} · {{ $moduleLabels[$module] ?? $module }} · {{ $label }}">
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

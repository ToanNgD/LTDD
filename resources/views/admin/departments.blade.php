@extends('layouts.app')

@section('title', 'Phòng ban | QLBA CPC1')

@section('content')
    <div class="admin-page">
        @include('layouts.partials.page-tabs', ['set' => 'user-admin'])
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-diagram-3 me-1"></i>Danh mục</span>
                <h1 class="admin-page-title">Quản lý phòng ban</h1>
                <p class="admin-page-subtitle">Tạo, cập nhật, tra cứu phòng ban. Đổi mã/tên không làm mất liên kết tài khoản và dữ liệu lịch sử.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-building"></i><span>{{ $departments->total() }} phòng ban</span></div>
        </header>

        <section class="card admin-panel-card mb-4">
            <div class="card-body">
                <form method="POST" action="{{ route('admin.departments.store') }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label for="department_code" class="form-label">Mã phòng ban</label>
                        <input id="department_code" class="form-control" name="code" value="{{ old('code') }}" maxlength="30" pattern="[A-Za-z0-9_\-]+" placeholder="VD: HCNS" required>
                    </div>
                    <div class="col-md-6">
                        <label for="department_name" class="form-label">Tên phòng ban</label>
                        <input id="department_name" class="form-control" name="name" value="{{ old('name') }}" maxlength="120" required>
                    </div>
                    <div class="col-md-3"><button class="btn btn-primary w-100" type="submit"><i class="bi bi-plus-lg me-1"></i>Thêm phòng ban</button></div>
                </form>
            </div>
        </section>

        <section class="card admin-panel-card">
            <div class="admin-user-filters">
                <form method="GET" action="{{ route('admin.departments.index') }}" class="row g-2 align-items-end">
                    <div class="col-md-9">
                        <label for="department_search" class="form-label">Tra cứu</label>
                        <input id="department_search" class="form-control" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Mã hoặc tên phòng ban">
                    </div>
                    <div class="col-md-3 d-flex gap-2"><button class="btn btn-primary flex-grow-1" type="submit">Tìm</button><a class="btn btn-outline-secondary" href="{{ route('admin.departments.index') }}">Đặt lại</a></div>
                </form>
            </div>
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead><tr><th>Mã</th><th>Tên phòng ban</th><th>Số tài khoản</th><th class="text-end">Cập nhật</th></tr></thead>
                    <tbody>
                    @forelse ($departments as $department)
                        <tr>
                            <td class="fw-semibold">{{ $department->code }}</td>
                            <td>{{ $department->name }}</td>
                            <td>{{ $department->users_count }}</td>
                            <td class="text-end">
                                <details>
                                    <summary class="btn btn-sm btn-outline-primary">Sửa</summary>
                                    <form method="POST" action="{{ route('admin.departments.update', $department) }}" class="row g-2 mt-2 text-start">
                                        @csrf
                                        @method('PUT')
                                        <div class="col-md-4"><input class="form-control form-control-sm" name="code" value="{{ $department->code }}" maxlength="30" required aria-label="Mã phòng ban"></div>
                                        <div class="col-md-6"><input class="form-control form-control-sm" name="name" value="{{ $department->name }}" maxlength="120" required aria-label="Tên phòng ban"></div>
                                        <div class="col-md-2"><button class="btn btn-sm btn-primary w-100" type="submit">Lưu</button></div>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="admin-empty-cell"><i class="bi bi-diagram-3"></i><span>Không tìm thấy phòng ban phù hợp.</span></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $departments->links('pagination::bootstrap-5') }}</div>
        </section>
    </div>
@endsection

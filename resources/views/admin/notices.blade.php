@extends('layouts.app')

@section('title', 'Quản lý thông báo | QLBA CPC1')

@section('content')
    @php
        $targetLabels = ['all' => 'Tất cả', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Nhân viên bếp'];
        $targetClasses = ['all' => 'admin-target-all', 'employee' => 'admin-target-employee', 'kitchen_staff' => 'admin-target-kitchen'];
    @endphp

    <div class="admin-page">
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-megaphone me-1"></i>Truyền thông nội bộ</span>
                <h1 class="admin-page-title">Quản lý thông báo</h1>
                <p class="admin-page-subtitle">Chỉnh sửa nội dung, đối tượng nhận và thời hạn hiển thị.</p>
            </div>
            <a class="btn btn-primary" href="#notice-create"><i class="bi bi-plus-lg me-1"></i>Đăng thông báo</a>
        </header>

        <section class="card admin-panel-card admin-notice-create mb-4" id="notice-create">
            <div class="card-header admin-panel-heading">
                <div>
                    <span class="admin-panel-icon"><i class="bi bi-megaphone"></i></span>
                    <span><strong>Đăng thông báo mới</strong><small>Chọn đối tượng nhận và thời hạn hiển thị</small></span>
                </div>
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('admin.notices.store') }}" class="row g-3">
                    @csrf
                    <div class="col-lg-6">
                        <label for="notice_title" class="form-label">Tiêu đề</label>
                        <input id="notice_title" class="form-control" name="title" value="{{ old('title') }}" maxlength="255" required>
                    </div>
                    <div class="col-lg-3">
                        <label for="notice_target" class="form-label">Đối tượng nhận</label>
                        <select id="notice_target" class="form-select" name="target_role" required>
                            <option value="all" @selected(old('target_role', 'all') === 'all')>Tất cả</option>
                            <option value="employee" @selected(old('target_role') === 'employee')>Nhân viên</option>
                            <option value="kitchen_staff" @selected(old('target_role') === 'kitchen_staff')>Nhân viên bếp</option>
                        </select>
                    </div>
                    <div class="col-lg-3">
                        <label for="notice_expires_at" class="form-label">Hết hạn lúc <span class="text-muted fw-normal">(tùy chọn)</span></label>
                        <input id="notice_expires_at" class="form-control" type="datetime-local" name="expires_at" value="{{ old('expires_at') }}">
                    </div>
                    <div class="col-12">
                        <label for="notice_content" class="form-label">Nội dung</label>
                        <textarea id="notice_content" class="form-control" name="content" rows="4" maxlength="10000" required>{{ old('content') }}</textarea>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Đăng thông báo</button>
                    </div>
                </form>
            </div>
        </section>

        <div class="admin-notice-summary mb-3">
            <i class="bi bi-info-circle"></i>
            <span>Thông báo trong trang hiện tại: <strong>{{ $notices->count() }}</strong></span>
        </div>

        <div class="row g-4">
            @forelse ($notices as $notice)
                <div class="col-xl-6">
                    <article class="card admin-panel-card admin-notice-card h-100" data-target="{{ $notice->target_role }}">
                        <div class="card-header admin-notice-card-header">
                            <span class="admin-target-pill {{ $targetClasses[$notice->target_role] ?? 'admin-target-all' }}">
                                <i class="bi bi-broadcast-pin me-1"></i>{{ $targetLabels[$notice->target_role] ?? $notice->target_role }}
                            </span>
                            <span class="small text-muted"><i class="bi bi-clock me-1"></i>{{ $notice->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('admin.notices.update', $notice) }}" class="admin-notice-form">
                                @csrf
                                @method('PUT')
                                <div class="mb-3">
                                    <label for="notice_title_{{ $notice->id }}" class="form-label">Tiêu đề</label>
                                    <input id="notice_title_{{ $notice->id }}" class="form-control" name="title" value="{{ $notice->title }}" required>
                                </div>
                                <div class="mb-3">
                                    <label for="notice_content_{{ $notice->id }}" class="form-label">Nội dung</label>
                                    <textarea id="notice_content_{{ $notice->id }}" class="form-control" name="content" rows="4" required>{{ $notice->content }}</textarea>
                                </div>
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="notice_target_{{ $notice->id }}" class="form-label">Đối tượng nhận</label>
                                        <select id="notice_target_{{ $notice->id }}" class="form-select" name="target_role" required>
                                            @foreach ($targetLabels as $target => $label)
                                                <option value="{{ $target }}" @selected($notice->target_role === $target)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="notice_expires_{{ $notice->id }}" class="form-label">Hết hạn lúc</label>
                                        <input id="notice_expires_{{ $notice->id }}" class="form-control" type="datetime-local" name="expires_at" value="{{ $notice->expires_at?->format('Y-m-d\TH:i') }}">
                                        <div class="form-text">Để trống nếu không tự hết hạn.</div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between align-items-center gap-2 mt-4">
                                    <span class="small text-muted">{{ $notice->expires_at ? 'Hết hạn '.$notice->expires_at->format('d/m/Y H:i') : 'Không giới hạn thời gian' }}</span>
                                    <button class="btn btn-outline-primary" type="submit"><i class="bi bi-floppy me-1"></i>Lưu thay đổi</button>
                                </div>
                            </form>
                            <form method="POST" action="{{ route('admin.notices.destroy', $notice) }}" class="border-top mt-3 pt-3" onsubmit="return confirm('Xóa thông báo này?')">
                                @csrf
                                @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash3 me-1"></i>Xóa thông báo</button>
                            </form>
                        </div>
                    </article>
                </div>
            @empty
                <div class="col-12">
                    <div class="admin-empty-state"><i class="bi bi-megaphone"></i><strong>Chưa có thông báo</strong><span>Bạn có thể tạo thông báo mới ở biểu mẫu phía trên.</span></div>
                </div>
            @endforelse
        </div>
        <div class="admin-pagination mt-4">{{ $notices->links() }}</div>
    </div>
@endsection

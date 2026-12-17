@extends('layouts.app')

@section('title', 'Quản lý thông báo | QLBA CPC1')

@section('content')
    @php
        $targetLabels = ['all' => 'Tất cả', 'employee' => 'Nhân viên', 'kitchen_staff' => 'Nhân viên bếp'];
        $targetClasses = ['all' => 'admin-target-all', 'employee' => 'admin-target-employee', 'kitchen_staff' => 'admin-target-kitchen'];
    @endphp

    <div class="admin-page" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-megaphone me-1"></i>Truyền thông nội bộ</span>
                <h1 class="admin-page-title">Quản lý thông báo</h1>
                <p class="admin-page-subtitle">Chỉnh sửa nội dung, đối tượng nhận và thời hạn hiển thị.</p>
            </div>
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#notice-create-modal"><i class="bi bi-plus-lg me-1"></i>Đăng thông báo</button>
        </header>

        <div class="modal fade" id="notice-create-modal" tabindex="-1" aria-labelledby="notice-create-title" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.notices.store') }}">
                    @csrf
                        <div class="modal-header">
                            <h2 class="modal-title fs-5" id="notice-create-title">Đăng thông báo mới</h2>
                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                        </div>
                        <div class="modal-body row g-3">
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
                        </div>
                        <div class="modal-footer">
                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                            <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i>Đăng thông báo</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <form class="list-filter-bar admin-panel-card mb-3" method="GET" action="{{ route('admin.notices.index') }}">
            <div class="flex-grow-1">
                <label class="form-label" for="notice_search">Tìm thông báo</label>
                <input class="form-control" id="notice_search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Tiêu đề hoặc nội dung" data-filter-control="search">
            </div>
            <div>
                <label class="form-label" for="notice_target_filter">Đối tượng nhận</label>
                <select class="form-select" id="notice_target_filter" name="target" data-filter-control="target">
                    @foreach ($targetLabels as $target => $label)
                        <option value="{{ $target }}" @selected(($filters['target'] ?? 'all') === $target)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button>
            <a class="btn btn-outline-secondary" href="{{ route('admin.notices.index') }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
        </form>

        <div class="admin-notice-summary mb-3">
            <i class="bi bi-info-circle"></i>
            <span>Thông báo trong trang hiện tại: <strong>{{ $notices->count() }}</strong></span>
        </div>

        <div class="row g-4">
            @forelse ($notices as $notice)
                <div class="col-xl-6" data-filter-item data-filter-target="{{ $notice->target_role }}">
                    <article class="card admin-panel-card admin-notice-card h-100" data-target="{{ $notice->target_role }}">
                        <div class="card-header admin-notice-card-header">
                            <span class="admin-target-pill {{ $targetClasses[$notice->target_role] ?? 'admin-target-all' }}">
                                <i class="bi bi-broadcast-pin me-1"></i>{{ $targetLabels[$notice->target_role] ?? $notice->target_role }}
                            </span>
                            <span class="small text-muted"><i class="bi bi-clock me-1"></i>{{ $notice->created_at?->format('d/m/Y H:i') }}</span>
                        </div>
                        <div class="card-body">
                            <h2 class="h5">{{ $notice->title }}</h2>
                            <p class="mb-3 pre-line">{{ $notice->content }}</p>
                            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap">
                                <span class="small text-muted">{{ $notice->expires_at ? 'Hết hạn '.$notice->expires_at->format('d/m/Y H:i') : 'Không giới hạn thời gian' }}</span>
                                <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#edit-notice-{{ $notice->id }}">
                                    <i class="bi bi-pencil-square me-1"></i>Chỉnh sửa
                                </button>
                            </div>
                            <div class="modal fade" id="edit-notice-{{ $notice->id }}" tabindex="-1" aria-labelledby="edit-notice-title-{{ $notice->id }}" aria-hidden="true">
                                <div class="modal-dialog modal-lg">
                                    <div class="modal-content">
                                        <form method="POST" action="{{ route('admin.notices.update', $notice) }}">
                                            @csrf
                                            @method('PUT')
                                            <div class="modal-header">
                                                <h2 class="modal-title fs-5" id="edit-notice-title-{{ $notice->id }}">Chỉnh sửa thông báo</h2>
                                                <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                            </div>
                                            <div class="modal-body row g-3">
                                                <div class="col-12">
                                                    <label for="notice_title_{{ $notice->id }}" class="form-label">Tiêu đề</label>
                                                    <input id="notice_title_{{ $notice->id }}" class="form-control" name="title" value="{{ $notice->title }}" required>
                                                </div>
                                                <div class="col-12">
                                                    <label for="notice_content_{{ $notice->id }}" class="form-label">Nội dung</label>
                                                    <textarea id="notice_content_{{ $notice->id }}" class="form-control" name="content" rows="4" required>{{ $notice->content }}</textarea>
                                                </div>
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
                                            <div class="modal-footer">
                                                <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                                <button class="btn btn-outline-primary" type="submit"><i class="bi bi-floppy me-1"></i>Lưu thay đổi</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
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
        <div class="admin-pagination mt-4">{{ $notices->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection

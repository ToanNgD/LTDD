@extends('layouts.app')

@section('title', 'Quản lý khiếu nại | QLBA CPC1')

@section('content')
    @php
        $statusLabels = ['pending' => 'Chờ bếp xử lý', 'escalated_admin' => 'Chờ Admin xử lý', 'resolved' => 'Đã giải quyết'];
        $statusClasses = ['pending' => 'text-bg-warning', 'escalated_admin' => 'text-bg-danger', 'resolved' => 'text-bg-success'];
    @endphp

    <div class="admin-page" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-chat-square-text me-1"></i>Chăm sóc nhân viên</span>
                <h1 class="admin-page-title">{{ $forKitchen ? 'Phản hồi suất ăn' : 'Quản lý phản hồi' }}</h1>
                <p class="admin-page-subtitle">{{ $forKitchen ? 'Xử lý góp ý của nhân viên hoặc chuyển nội dung cần hỗ trợ lên Admin.' : 'Theo dõi phản hồi được chuyển từ bộ phận bếp.' }}</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-inboxes"></i><span>{{ $complaints->total() }} phản ánh</span></div>
        </header>

        <form class="list-filter-bar admin-panel-card mb-3" method="GET" action="{{ $forKitchen ? route('kitchen.feedbacks.index') : route('admin.complaints.index') }}">
            <div class="flex-grow-1">
                <label class="form-label" for="complaint_search">Tìm khiếu nại</label>
                <input class="form-control" id="complaint_search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Tên, mã nhân viên hoặc nội dung" data-filter-control="search">
            </div>
            @unless ($forKitchen)
                <div>
                    <label class="form-label" for="complaint_status">Trạng thái</label>
                    <select class="form-select" id="complaint_status" name="status" data-filter-control="status">
                        <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>Tất cả trạng thái</option>
                        <option value="pending" @selected(($filters['status'] ?? '') === 'pending')>Chờ xử lý</option>
                        <option value="escalated_admin" @selected(($filters['status'] ?? '') === 'escalated_admin')>Chờ Admin xử lý</option>
                        <option value="resolved" @selected(($filters['status'] ?? '') === 'resolved')>Đã giải quyết</option>
                    </select>
                </div>
            @endunless
            <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button>
            <a class="btn btn-outline-secondary" href="{{ $forKitchen ? route('kitchen.feedbacks.index') : route('admin.complaints.index') }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
        </form>

        <div class="admin-complaint-list">
            @forelse ($complaints as $complaint)
                <article class="card admin-panel-card admin-complaint-card" data-filter-item data-filter-status="{{ $complaint->status }}">
                    <div class="card-body">
                        <div class="admin-complaint-heading">
                            <div class="admin-complaint-person">
                                <span class="admin-complaint-avatar"><i class="bi bi-person"></i></span>
                                <div>
                                    <span class="admin-eyebrow">{{ $complaint->category }}</span>
                                    <h2 class="h5 mb-1">{{ $complaint->user?->full_name ?: $complaint->user?->email }}</h2>
                                    <div class="small text-muted">{{ $complaint->user?->employee_code ?: 'Chưa có mã nhân viên' }}</div>
                                </div>
                            </div>
                            <span class="badge rounded-pill {{ $statusClasses[$complaint->status] ?? 'text-bg-secondary' }}">{{ $statusLabels[$complaint->status] ?? $complaint->status }}</span>
                        </div>

                        <div class="admin-complaint-meta">
                            <span><i class="bi bi-calendar-event me-1"></i>Ngày ăn: {{ $complaint->mealRegistration?->serve_date?->format('d/m/Y') ?: '—' }}</span>
                            <span><i class="bi bi-clock me-1"></i>Gửi lúc: {{ $complaint->created_at?->format('d/m/Y H:i') ?: '—' }}</span>
                        </div>
                        <div class="admin-complaint-content">{{ $complaint->content ?: $complaint->description }}</div>

                        @if ($complaint->image_path)
                            <div class="admin-evidence-list">
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" alt="Ảnh minh chứng" loading="lazy">
                                </a>
                            </div>
                        @endif

                        @if ($complaint->reply_content)
                            <div class="alert alert-success py-2"><strong>Đã phản hồi:</strong> {{ $complaint->reply_content }}</div>
                        @endif
                        @if ($complaint->status !== 'resolved' && (! $forKitchen || $complaint->status === 'pending'))
                            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#complaint-response-{{ $complaint->id }}">
                                <i class="bi bi-send-check me-1"></i>{{ $forKitchen ? 'Xử lý phản hồi' : 'Phản hồi' }}
                            </button>
                        @endif
                        <div class="modal fade" id="complaint-response-{{ $complaint->id }}" tabindex="-1" aria-labelledby="complaint-response-title-{{ $complaint->id }}" aria-hidden="true">
                            <div class="modal-dialog">
                                <div class="modal-content">
                                    <form method="POST" action="{{ $forKitchen ? route('kitchen.feedbacks.update', $complaint) : route('admin.complaints.update', $complaint) }}">
                                        @csrf
                                        <div class="modal-header">
                <h2 class="modal-title fs-5" id="complaint-response-title-{{ $complaint->id }}">Xử lý phản hồi nhân viên</h2>
                                            <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                                        </div>
                                        <div class="modal-body">
                                            <div class="mb-3">
                                                <label for="complaint_action_{{ $complaint->id }}" class="form-label">Thao tác</label>
                                                <select id="complaint_action_{{ $complaint->id }}" class="form-select" name="action" required>
                                                    <option value="reply">Phản hồi và hoàn tất</option>
                                                    @if ($forKitchen)
                                                        <option value="escalate">Chuyển Admin xử lý</option>
                                                    @endif
                                                </select>
                                            </div>
                                            <div>
                                                <label for="complaint_reply_{{ $complaint->id }}" class="form-label">Phản hồi nhân viên</label>
                                                <textarea id="complaint_reply_{{ $complaint->id }}" class="form-control" name="reply_content" rows="3">{{ old('reply_content') }}</textarea>
                                            </div>
                                            @if ($forKitchen)
                                                <div class="mt-3">
                                                    <label for="complaint_escalate_{{ $complaint->id }}" class="form-label">Lý do chuyển Admin</label>
                                                    <textarea id="complaint_escalate_{{ $complaint->id }}" class="form-control" name="escalate_reason" rows="2"></textarea>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                            <button class="btn btn-primary" type="submit"><i class="bi bi-send-check me-1"></i>Lưu phản hồi</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </article>
            @empty
                <div class="admin-empty-state"><i class="bi bi-chat-square-heart"></i><strong>Chưa có khiếu nại</strong><span>Phản ánh mới của nhân viên sẽ xuất hiện tại đây.</span></div>
            @endforelse
        </div>
        <div class="admin-pagination mt-4">{{ $complaints->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection

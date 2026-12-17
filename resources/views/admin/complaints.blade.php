@extends('layouts.app')

@section('title', 'Phản hồi suất ăn | QLBA CPC1')

@section('content')
    @php
        $statusLabels = \App\Models\Feedback::STATUS_LABELS;
        $statusClasses = ['pending' => 'text-bg-warning', 'escalated_admin' => 'text-bg-danger', 'resolved' => 'text-bg-success'];
        $indexRoute = $forKitchen ? route('kitchen.feedbacks.index') : route('admin.complaints.index');
    @endphp

    <div class="admin-page" data-list-filter>
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-chat-square-text me-1"></i>Phản hồi sau bữa ăn</span>
                <h1 class="admin-page-title">{{ $forKitchen ? 'Phản hồi nhân viên' : 'Quản lý phản hồi' }}</h1>
                <p class="admin-page-subtitle">
                    {{ $forKitchen
                        ? 'Bếp trả lời phản hồi Chờ xử lý hoặc chuyển Admin khi vượt thẩm quyền. Phản hồi Chờ Admin chỉ được xem.'
                        : 'Admin xem toàn bộ và trả lời phản hồi Chờ xử lý hoặc Chờ Admin.' }}
                    Đủ 2 ngày làm việc chưa xử lý thì tự chuyển Admin; quá 3 ngày làm việc gắn cờ quá hạn (Thứ Hai – Thứ Bảy).
                </p>
            </div>
            <div class="admin-header-date"><i class="bi bi-inboxes"></i><span>{{ $complaints->total() }} phản hồi</span></div>
        </header>

        <form class="list-filter-bar admin-panel-card mb-3" method="GET" action="{{ $indexRoute }}">
            <div class="flex-grow-1">
                <label class="form-label" for="complaint_search">Tìm phản hồi</label>
                <input class="form-control" id="complaint_search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Tên, mã nhân viên hoặc nội dung" data-filter-control="search">
            </div>
            <div>
                <label class="form-label" for="complaint_status">Trạng thái</label>
                <select class="form-select" id="complaint_status" name="status" data-filter-control="status">
                    <option value="all" @selected(($filters['status'] ?? 'all') === 'all')>Tất cả trạng thái</option>
                    @foreach ($statusLabels as $value => $label)
                        <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-check align-self-end mb-2">
                <input class="form-check-input" type="checkbox" id="complaint_overdue" name="overdue" value="1" @checked(! empty($filters['overdue']))>
                <label class="form-check-label" for="complaint_overdue">Chỉ phản hồi quá hạn</label>
            </div>
            <button class="btn btn-primary" type="submit"><i class="bi bi-funnel me-1"></i>Lọc</button>
            <a class="btn btn-outline-secondary" href="{{ $indexRoute }}" aria-label="Xóa bộ lọc" title="Xóa bộ lọc"><i class="bi bi-x-lg"></i></a>
        </form>

        <div class="admin-complaint-list">
            @forelse ($complaints as $complaint)
                @php
                    $canReply = $complaint->status !== 'resolved' && ($forKitchen ? $complaint->status === 'pending' : true);
                @endphp
                <article class="card admin-panel-card admin-complaint-card" data-filter-item data-filter-status="{{ $complaint->status }}">
                    <div class="card-body">
                        <div class="admin-complaint-heading">
                            <div class="admin-complaint-person">
                                <span class="admin-complaint-avatar"><i class="bi bi-person"></i></span>
                                <div>
                                    @if ($complaint->category)<span class="admin-eyebrow">{{ $complaint->category }}</span>@endif
                                    <h2 class="h5 mb-1">{{ $complaint->user?->full_name ?: $complaint->user?->email }}</h2>
                                    <div class="small text-muted">{{ $complaint->user?->employee_code ?: 'Chưa có mã nhân viên' }} · {{ $complaint->user?->department?->name ?: 'Chưa có phòng ban' }}</div>
                                </div>
                            </div>
                            <div class="text-end">
                                <span class="badge rounded-pill {{ $statusClasses[$complaint->status] ?? 'text-bg-secondary' }}">{{ $statusLabels[$complaint->status] ?? $complaint->status }}</span>
                                @if ($complaint->overdue_at)
                                    <span class="badge rounded-pill text-bg-dark d-block mt-1">Quá hạn xử lý</span>
                                @endif
                            </div>
                        </div>

                        <div class="admin-complaint-meta">
                            <span><i class="bi bi-calendar-event me-1"></i>Ngày ăn: {{ $complaint->mealRegistration?->serve_date?->format('d/m/Y') ?: '—' }}</span>
                            <span><i class="bi bi-clock me-1"></i>Gửi lúc: {{ $complaint->created_at?->format('H:i d/m/Y') ?: '—' }}</span>
                            @if ($complaint->escalate_due_at && $complaint->status === 'pending')
                                <span><i class="bi bi-arrow-up-right-circle me-1"></i>Tự chuyển Admin lúc: {{ $complaint->escalate_due_at->format('H:i d/m/Y') }}</span>
                            @endif
                            @if ($complaint->sla_deadline_at)
                                <span><i class="bi bi-alarm me-1"></i>Hạn xử lý: {{ $complaint->sla_deadline_at->format('H:i d/m/Y') }}</span>
                            @endif
                        </div>
                        <div class="admin-complaint-content pre-line">{{ $complaint->content }}</div>
                        @if ($complaint->escalate_reason)
                            <div class="small text-muted mt-1">Lý do chuyển Admin: {{ $complaint->escalate_reason }}</div>
                        @endif

                        @if ($complaint->image_path)
                            <div class="admin-evidence-list">
                                <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" target="_blank" rel="noopener noreferrer">
                                    <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($complaint->image_path) }}" alt="Ảnh đính kèm phản hồi" loading="lazy">
                                </a>
                            </div>
                        @endif

                        @if ($complaint->reply_content)
                            <div class="alert alert-success py-2"><strong>Đã trả lời</strong> ({{ $complaint->replier?->full_name }} · {{ $complaint->replied_at?->format('H:i d/m/Y') }}): {{ $complaint->reply_content }}</div>
                        @endif
                        @if ($canReply)
                            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#complaint-response-{{ $complaint->id }}">
                                <i class="bi bi-send-check me-1"></i>{{ $forKitchen ? 'Xử lý phản hồi' : 'Trả lời' }}
                            </button>
                        @elseif ($forKitchen && $complaint->status === 'escalated_admin')
                            <span class="small text-muted"><i class="bi bi-eye me-1"></i>Đang chờ Admin xử lý – Bếp chỉ xem.</span>
                        @endif
                        @if ($canReply)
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
                                                    <option value="reply">Trả lời và chuyển Đã xử lý</option>
                                                    @if ($forKitchen)
                                                        <option value="escalate">Chuyển Admin xử lý</option>
                                                    @endif
                                                </select>
                                            </div>
                                            <div>
                                                <label for="complaint_reply_{{ $complaint->id }}" class="form-label">Câu trả lời gửi nhân viên</label>
                                                <textarea id="complaint_reply_{{ $complaint->id }}" class="form-control" name="reply_content" rows="3" maxlength="3000">{{ old('reply_content') }}</textarea>
                                            </div>
                                            @if ($forKitchen)
                                                <div class="mt-3">
                                                    <label for="complaint_escalate_{{ $complaint->id }}" class="form-label">Lý do chuyển Admin (vượt thẩm quyền hoặc liên quan chính Bếp)</label>
                                                    <textarea id="complaint_escalate_{{ $complaint->id }}" class="form-control" name="escalate_reason" rows="2" maxlength="3000"></textarea>
                                                </div>
                                            @endif
                                        </div>
                                        <div class="modal-footer">
                                            <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Hủy</button>
                                            <button class="btn btn-primary" type="submit"><i class="bi bi-send-check me-1"></i>Lưu</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>
                </article>
            @empty
                <div class="admin-empty-state"><i class="bi bi-chat-square-heart"></i><strong>Chưa có phản hồi</strong><span>Phản hồi mới của nhân viên sẽ xuất hiện tại đây.</span></div>
            @endforelse
        </div>
        <div class="admin-pagination mt-4">{{ $complaints->links('pagination::bootstrap-5') }}</div>
    </div>
@endsection

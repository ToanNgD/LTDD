@extends('layouts.app')

@section('title', 'Quản lý khiếu nại | QLBA CPC1')

@section('content')
    @php
        $statusLabels = ['new' => 'Mới tiếp nhận', 'pending' => 'Chờ xử lý', 'in_progress' => 'Đang xử lý', 'resolved' => 'Đã giải quyết', 'rejected' => 'Từ chối'];
        $statusClasses = ['new' => 'text-bg-primary', 'pending' => 'text-bg-warning', 'in_progress' => 'text-bg-warning', 'resolved' => 'text-bg-success', 'rejected' => 'text-bg-secondary'];
    @endphp

    <div class="admin-page">
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-chat-square-text me-1"></i>Chăm sóc nhân viên</span>
                <h1 class="admin-page-title">Quản lý khiếu nại</h1>
                <p class="admin-page-subtitle">Theo dõi phản ánh về suất ăn và gửi phản hồi xử lý.</p>
            </div>
            <div class="admin-header-date"><i class="bi bi-inboxes"></i><span>{{ $complaints->total() }} phản ánh</span></div>
        </header>

        <div class="admin-complaint-list">
            @forelse ($complaints as $complaint)
                <article class="card admin-panel-card admin-complaint-card">
                    <div class="card-body">
                        <div class="admin-complaint-heading">
                            <div class="admin-complaint-person">
                                <span class="admin-complaint-avatar"><i class="bi bi-person"></i></span>
                                <div>
                                    <span class="admin-eyebrow">{{ $complaint->complaint_type }}</span>
                                    <h2 class="h5 mb-1">{{ $complaint->user?->employeeProfile?->full_name ?: $complaint->user?->email }}</h2>
                                    <div class="small text-muted">{{ $complaint->user?->employeeProfile?->student_id_no ?: 'Chưa có mã nhân viên' }}</div>
                                </div>
                            </div>
                            <span class="badge rounded-pill {{ $statusClasses[$complaint->status] ?? 'text-bg-secondary' }}">{{ $statusLabels[$complaint->status] ?? $complaint->status }}</span>
                        </div>

                        <div class="admin-complaint-meta">
                            <span><i class="bi bi-calendar-event me-1"></i>Ngày ăn: {{ $complaint->meal_date?->format('d/m/Y') ?: '—' }}</span>
                            <span><i class="bi bi-clock me-1"></i>Gửi lúc: {{ $complaint->created_date?->format('d/m/Y H:i') ?: '—' }}</span>
                        </div>
                        <div class="admin-complaint-content">{{ $complaint->content ?: $complaint->description }}</div>

                        @if ($complaint->evidence_images && count($complaint->evidence_images))
                            <div class="admin-evidence-list">
                                @foreach ($complaint->evidence_images as $image)
                                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image) }}" target="_blank" rel="noopener noreferrer">
                                        <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($image) }}" alt="Ảnh minh chứng {{ $loop->iteration }}" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif

                        <form method="POST" action="{{ route('admin.complaints.update', $complaint) }}" class="admin-complaint-response">
                            @csrf
                            <div>
                                <label for="complaint_status_{{ $complaint->id }}" class="form-label">Trạng thái xử lý</label>
                                <select id="complaint_status_{{ $complaint->id }}" class="form-select" name="status" required>
                                    <option value="in_progress" @selected($complaint->status === 'in_progress')>Đang xử lý</option>
                                    <option value="resolved" @selected($complaint->status === 'resolved')>Đã giải quyết</option>
                                    <option value="rejected" @selected($complaint->status === 'rejected')>Từ chối</option>
                                </select>
                            </div>
                            <div class="admin-complaint-reply">
                                <label for="complaint_reply_{{ $complaint->id }}" class="form-label">Phản hồi nhân viên</label>
                                <textarea id="complaint_reply_{{ $complaint->id }}" class="form-control" name="response_note" rows="2">{{ $complaint->response_note ?: $complaint->admin_note }}</textarea>
                            </div>
                            <div class="admin-complaint-submit">
                                <button class="btn btn-primary w-100" type="submit"><i class="bi bi-send-check me-1"></i>Lưu phản hồi</button>
                            </div>
                        </form>
                    </div>
                </article>
            @empty
                <div class="admin-empty-state"><i class="bi bi-chat-square-heart"></i><strong>Chưa có khiếu nại</strong><span>Phản ánh mới của nhân viên sẽ xuất hiện tại đây.</span></div>
            @endforelse
        </div>
        <div class="admin-pagination mt-4">{{ $complaints->links() }}</div>
    </div>
@endsection

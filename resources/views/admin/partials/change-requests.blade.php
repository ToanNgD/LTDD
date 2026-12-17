{{-- UC-3.8: Admin xử lý đề xuất điều chỉnh thực đơn đã duyệt (TD07, TD10). --}}
@php($crLabels = \App\Models\MenuChangeRequest::STATUS_LABELS)
<section class="card admin-panel-card mt-4">
    <div class="card-header admin-panel-heading">
        <div>
            <span class="admin-panel-icon"><i class="bi bi-pencil-square"></i></span>
            <span><strong>Đề xuất điều chỉnh thực đơn</strong><small>Hạn xử lý: 17:00 ngày làm việc liền trước ngày áp dụng</small></span>
        </div>
        <span class="badge rounded-pill text-bg-primary">{{ $pendingChangeRequests }} chờ duyệt</span>
    </div>
    <div class="table-responsive">
        <table class="table admin-table align-middle mb-0">
            <thead><tr><th>Ngày áp dụng</th><th>Món hiện tại → đề xuất</th><th>Người gửi</th><th>Hạn xử lý</th><th>Trạng thái</th><th>Xử lý</th></tr></thead>
            <tbody>
            @forelse ($changeRequests as $changeRequest)
                <tr>
                    <td class="text-nowrap fw-semibold">{{ $changeRequest->menu?->serve_date?->format('d/m/Y') }}</td>
                    <td>
                        <div class="small text-muted pre-line">{{ $changeRequest->original_dishes }}</div>
                        <div class="fw-semibold pre-line">→ {{ $changeRequest->proposed_dishes }}</div>
                        <div class="small">Lý do: {{ $changeRequest->reason }}</div>
                        @if ($changeRequest->proposed_note)<div class="small text-muted">Ghi chú: {{ $changeRequest->proposed_note }}</div>@endif
                    </td>
                    <td>{{ $changeRequest->requester?->full_name }}<small class="d-block text-muted">{{ $changeRequest->created_at?->format('H:i d/m/Y') }}</small></td>
                    <td class="text-nowrap {{ $changeRequest->expires_at?->isPast() && $changeRequest->status === 'pending' ? 'text-danger' : '' }}">{{ $changeRequest->expires_at?->format('H:i d/m/Y') }}</td>
                    <td>
                        <span class="badge {{ $changeRequest->status === 'approved' ? 'text-bg-success' : ($changeRequest->status === 'pending' ? 'text-bg-warning' : 'text-bg-secondary') }}">{{ $crLabels[$changeRequest->status] ?? $changeRequest->status }}</span>
                        @if ($changeRequest->review_note && $changeRequest->status !== 'pending')<div class="small text-muted">{{ $changeRequest->review_note }}</div>@endif
                    </td>
                    <td>
                        @if ($changeRequest->status === 'pending' && auth()->user()->hasRole('admin'))
                            <form method="POST" action="{{ route('admin.menu-change-requests.review', $changeRequest) }}" class="mb-2" onsubmit="return confirm('Phê duyệt đề xuất? Thực đơn ngày {{ $changeRequest->menu?->serve_date?->format('d/m/Y') }} sẽ đổi sang món đề xuất và nhân viên đã đăng ký được thông báo.')">
                                @csrf
                                <input type="hidden" name="decision" value="approve">
                                <button class="btn btn-success btn-sm" type="submit">Duyệt</button>
                            </form>
                            <details>
                                <summary class="btn btn-outline-danger btn-sm">Từ chối</summary>
                                <form method="POST" action="{{ route('admin.menu-change-requests.review', $changeRequest) }}" class="mt-2">
                                    @csrf
                                    <input type="hidden" name="decision" value="reject">
                                    <label class="form-label small" for="cr-review-{{ $changeRequest->id }}">Lý do từ chối</label>
                                    <textarea class="form-control form-control-sm mb-2" id="cr-review-{{ $changeRequest->id }}" name="review_note" rows="2" required></textarea>
                                    <button class="btn btn-outline-danger btn-sm" type="submit">Xác nhận từ chối</button>
                                </form>
                            </details>
                        @else
                            <span class="small text-muted">{{ $changeRequest->reviewer?->full_name ? 'Xử lý bởi '.$changeRequest->reviewer->full_name : '—' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="admin-empty-cell"><i class="bi bi-inbox"></i><span>Chưa có đề xuất điều chỉnh.</span></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

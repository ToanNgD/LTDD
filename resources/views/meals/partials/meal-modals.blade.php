{{--
    Hộp thoại của từng suất ăn: "Mã QR nhận suất" (chỉ suất đang Đã đăng ký) và "Chi tiết suất ăn".
    Đặt ngoài bảng để hộp thoại không bị cắt trong vùng cuộn của bảng.
    Biến: $modalMeals (danh sách suất), $mealDetails (MealDetailService::forMeals), $prefix.
--}}
@php
    $prefix = $prefix ?? 'meal';
    $modalStatusClasses = ['registered' => 'text-bg-primary', 'checked_in' => 'text-bg-success', 'no_show' => 'text-bg-danger', 'cancelled' => 'text-bg-secondary', 'transferred' => 'text-bg-info'];
@endphp
@foreach ($modalMeals as $modalMeal)
    @php
        $detail = $mealDetails[$modalMeal->id] ?? ['dishes' => null, 'menu_label' => 'Chưa có thực đơn', 'logs' => collect()];
        $dateLabel = \App\Support\VnDate::label($modalMeal->serve_date);
        $qrId = $prefix.'-qr-'.$modalMeal->id;
        $detailId = $prefix.'-detail-'.$modalMeal->id;
    @endphp
    @if ($modalMeal->status === 'registered' && $modalMeal->qr_token)
        <div class="modal fade" id="{{ $qrId }}" tabindex="-1" aria-labelledby="{{ $qrId }}-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-sm meal-qr-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title fs-5" id="{{ $qrId }}-title">Mã QR nhận suất<small class="d-block text-muted fs-6 fw-normal">{{ $dateLabel }} · Bữa trưa</small></h2>
                        <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                    </div>
                    <div class="modal-body text-center" data-meal-qr data-token="{{ $modalMeal->qr_token }}">
                        <canvas class="meal-qr-canvas" role="img" aria-label="Mã QR nhận suất ngày {{ $modalMeal->serve_date->format('d/m/Y') }}"></canvas>
                        <p class="small text-muted mb-1" data-qr-message role="status"></p>
                        <code class="d-block text-break small">{{ $modalMeal->qr_token }}</code>
                        <form method="POST" action="{{ route('employee.meals.reissue-qr', $modalMeal) }}" class="mt-3" data-confirm="Cấp lại mã QR? Mã hiện tại sẽ bị vô hiệu ngay.">
                            @csrf
                            <button class="btn btn-sm btn-outline-warning" type="submit"><i class="bi bi-arrow-repeat me-1"></i>Cấp lại mã QR (mất/lộ mã)</button>
                        </form>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-primary" type="button" data-bs-target="#{{ $detailId }}" data-bs-toggle="modal">Xem chi tiết suất ăn</button>
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Đóng</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
    <div class="modal fade" id="{{ $detailId }}" tabindex="-1" aria-labelledby="{{ $detailId }}-title" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="{{ $detailId }}-title">Chi tiết suất ăn<small class="d-block text-muted fs-6 fw-normal">{{ $dateLabel }}</small></h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Đóng"></button>
                </div>
                <div class="modal-body">
                    <dl class="meal-detail-list">
                        <dt>Ngày ăn</dt><dd>{{ $dateLabel }}</dd>
                        <dt>Ca ăn</dt><dd>Bữa trưa</dd>
                        <dt>Trạng thái</dt><dd><span class="badge rounded-pill {{ $modalStatusClasses[$modalMeal->status] ?? 'text-bg-secondary' }}">{{ \App\Models\MealRegistration::STATUS_LABELS[$modalMeal->status] ?? $modalMeal->status }}</span></dd>
                        <dt>Nguồn</dt><dd>{{ $modalMeal->source === 'transfer' ? 'Nhận từ nhượng suất' : 'Tự đăng ký' }}</dd>
                        <dt>Đăng ký lúc</dt><dd>{{ $modalMeal->created_at?->format('d/m/Y H:i') ?? 'Không có dữ liệu' }}</dd>
                        @if ($modalMeal->checkin?->checked_at)
                            <dt>Nhận suất lúc</dt>
                            <dd>{{ $modalMeal->checkin->checked_at->format('d/m/Y H:i') }} · {{ $modalMeal->checkin->method === 'qr' ? 'Quét QR' : 'Check-in thủ công' }}@if ($modalMeal->checkin->is_override) · Ghi đè No-show{{ isset(\App\Models\MealCheckin::OVERRIDE_TYPES[$modalMeal->checkin->override_type]) ? ' ('.\App\Models\MealCheckin::OVERRIDE_TYPES[$modalMeal->checkin->override_type].')' : '' }}@endif</dd>
                        @endif
                        @if ($modalMeal->cancelled_at)
                            <dt>Hủy lúc</dt><dd>{{ $modalMeal->cancelled_at->format('d/m/Y H:i') }}</dd>
                        @endif
                    </dl>
                    <h3 class="meal-detail-heading">Thực đơn ngày ăn <span class="badge rounded-pill text-bg-light border fw-normal">{{ $detail['menu_label'] }}</span></h3>
                    @if ($detail['dishes'])
                        <div class="meal-detail-menu pre-line">{{ $detail['dishes'] }}</div>
                    @else
                        <p class="small text-muted mb-0">Chưa có thực đơn được công bố cho ngày này.</p>
                    @endif
                    <h3 class="meal-detail-heading">Diễn biến của suất</h3>
                    @if ($detail['logs']->isEmpty())
                        <p class="small text-muted mb-0">Chưa có ghi nhận thao tác cho suất này.</p>
                    @else
                        <ol class="meal-detail-timeline">
                            @foreach ($detail['logs'] as $log)
                                <li><time>{{ $log['time']?->format('d/m/Y H:i') }}</time><strong>{{ $log['label'] }}</strong>@if ($log['note'])<span>{{ $log['note'] }}</span>@endif</li>
                            @endforeach
                        </ol>
                    @endif
                </div>
                <div class="modal-footer">
                    @if ($modalMeal->status === 'registered' && $modalMeal->qr_token)
                        <button class="btn btn-primary" type="button" data-bs-target="#{{ $qrId }}" data-bs-toggle="modal"><i class="bi bi-qr-code me-1"></i>Xem QR nhận suất</button>
                    @endif
                    @if (isset($feedbackEligibleMeals) && $feedbackEligibleMeals->contains('id', $modalMeal->id))
                        <button class="btn btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#employee-complaint-modal" data-feedback-meal-id="{{ $modalMeal->id }}"><i class="bi bi-chat-left-text me-1"></i>Phản hồi</button>
                    @else
                        <button class="btn btn-outline-secondary" type="button" disabled title="Phản hồi khả dụng sau khi check-in và trong thời hạn cho phép"><i class="bi bi-chat-left-text me-1"></i>Phản hồi</button>
                    @endif
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Đóng</button>
                </div>
            </div>
        </div>
    </div>
@endforeach

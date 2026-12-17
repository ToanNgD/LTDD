{{-- Thao tác trên một suất của chính mình: xem QR (không tự cấp lại), cấp lại QR khi mất/lộ mã, hủy, đổi ngày (UC-4.2, UC-4.3, CI01, DK05). --}}
@php
    $canCancel = $meal->status === 'registered' && now()->lt($meal->serve_date->copy()->startOfDay());
    $prefix = $prefix ?? 'meal';
@endphp
@if ($meal->status === 'registered')
    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $prefix }}-code-{{ $meal->id }}" aria-expanded="false" aria-controls="{{ $prefix }}-code-{{ $meal->id }}">Xem QR nhận suất</button>
    <div id="{{ $prefix }}-code-{{ $meal->id }}" class="collapse mt-2 text-center" data-meal-qr data-token="{{ $meal->qr_token }}">
        <canvas class="meal-qr-canvas" role="img" aria-label="Mã QR nhận suất ngày {{ $meal->serve_date->format('d/m/Y') }}"></canvas>
        <p class="small text-muted mb-1" data-qr-message role="status">Xuất trình mã tại quầy Bếp. Xem mã không cấp lại mã mới.</p>
        <code class="d-block text-break">{{ $meal->qr_token }}</code>
        <form method="POST" action="{{ route('employee.meals.reissue-qr', $meal) }}" class="mt-2" onsubmit="return confirm('Cấp lại mã QR? Mã hiện tại sẽ bị vô hiệu ngay.')">
            @csrf
            <button class="btn btn-sm btn-outline-warning" type="submit"><i class="bi bi-arrow-repeat me-1"></i>Cấp lại mã QR (mất/lộ mã)</button>
        </form>
    </div>
@endif
@if ($canCancel)
    <form method="POST" action="{{ route('employee.meals.cancel') }}" class="d-inline-flex" onsubmit="return confirm('Bạn có chắc muốn hủy suất ăn ngày {{ $meal->serve_date->format('d/m/Y') }}?')">
        @csrf
        @method('DELETE')
        <input type="hidden" name="meal_date" value="{{ $meal->serve_date->toDateString() }}">
        <input type="hidden" name="meal_type" value="{{ $meal->shift }}">
        <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-x-lg me-1"></i>Hủy suất</button>
    </form>
    <details class="d-inline-block text-start mt-1">
        <summary class="btn btn-sm btn-outline-secondary">Đổi ngày</summary>
        <form method="POST" action="{{ route('employee.meals.change-date', $meal) }}" class="mt-2" onsubmit="return confirm('Đổi ngày sẽ hủy suất hiện tại trước, sau đó đăng ký ngày mới. Nếu đăng ký mới thất bại, suất cũ không được tự khôi phục. Tiếp tục?')">
            @csrf
            <label class="form-label small" for="{{ $prefix }}-new-date-{{ $meal->id }}">Ngày ăn mới</label>
            <input class="form-control form-control-sm mb-2" id="{{ $prefix }}-new-date-{{ $meal->id }}" type="date" name="new_date" min="{{ today()->toDateString() }}" required>
            <button class="btn btn-sm btn-primary" type="submit">Hủy suất cũ và đăng ký ngày mới</button>
        </form>
    </details>
@elseif ($meal->status !== 'registered')
    <span class="text-muted small">—</span>
@endif

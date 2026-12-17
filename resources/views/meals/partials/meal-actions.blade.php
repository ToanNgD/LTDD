{{-- Thao tác trên một suất của chính mình: xem QR trong hộp thoại (cấp lại QR khi mất/lộ mã nằm trong hộp thoại), hủy, đổi ngày (UC-4.2, UC-4.3, CI01, DK05). --}}
@php
    $canCancel = $meal->status === 'registered' && now()->lt($meal->serve_date->copy()->startOfDay());
    $prefix = $prefix ?? 'meal';
@endphp
@if ($meal->status === 'registered' && $meal->qr_token)
    {{-- Mở hộp thoại QR (meal-modals.blade.php) thay vì mở rộng trong bảng. --}}
    <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#{{ $prefix }}-qr-{{ $meal->id }}"><i class="bi bi-qr-code me-1"></i>Xem QR nhận suất</button>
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

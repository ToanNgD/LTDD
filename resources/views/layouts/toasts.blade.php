<div class="toast-container app-toast-container" data-toast-container aria-label="Thông báo hệ thống">
    @foreach (['success' => 'Thành công', 'error' => 'Không thể thực hiện', 'warning' => 'Lưu ý', 'info' => 'Thông tin', 'status' => 'Thông tin'] as $type => $title)
        @if (is_string(session($type)) && session($type) !== '')
            <div class="toast show app-toast app-toast--{{ $type === 'status' ? 'info' : $type }}" data-app-toast data-type="{{ $type === 'status' ? 'info' : $type }}" role="{{ in_array($type, ['error', 'warning']) ? 'alert' : 'status' }}" aria-live="{{ in_array($type, ['error', 'warning']) ? 'assertive' : 'polite' }}" aria-atomic="true">
                <div class="toast-header"><strong class="me-auto">{{ $title }}</strong><button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Đóng thông báo"></button></div>
                <div class="toast-body">{{ session($type) }}</div>
            </div>
        @endif
    @endforeach
    @if ($errors->any())
        <div class="toast show app-toast app-toast--error" data-app-toast data-type="error" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header"><strong class="me-auto">Vui lòng kiểm tra thông tin</strong><button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Đóng thông báo"></button></div>
            <div class="toast-body"><ul class="mb-0 ps-3">@foreach ($errors->getMessages() as $errorKey => $errorMessages)@foreach ($errorMessages as $error)<li data-error-key="{{ $errorKey }}">{{ $error }}</li>@endforeach @endforeach</ul></div>
        </div>
    @endif
</div>
@if ($errors->any())
    <div hidden data-validation-errors="{{ json_encode($errors->getMessages(), JSON_UNESCAPED_UNICODE) }}" data-error-form="{{ old('_form') }}"></div>
@endif

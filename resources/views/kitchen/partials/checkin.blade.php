{{-- CI02–CI06: tra cứu → đối chiếu danh tính → xác nhận phát suất. Không ghi nhận ngoại tuyến. --}}
@php($candidates = session('checkinCandidates', []))
<section class="card portal-panel" data-qr-scanner data-preview-url="{{ route('kitchen.checkins.preview') }}" data-store-url="{{ route('kitchen.checkins.store') }}">
    <div class="card-body">
        <h2 class="h5 mb-3">Check-in bằng mã QR</h2>
        <p class="text-muted small">Quét QR nhân viên xuất trình, đối chiếu họ tên, mã nhân viên, phòng ban và ảnh rồi bấm <strong>Xác nhận phát suất</strong>. Chỉ phát khay sau khi hệ thống báo đã lưu thành công.</p>
        <div class="d-flex flex-wrap gap-2 mb-3">
            <button class="btn btn-primary" type="button" data-camera-start>Bật camera</button>
            <button class="btn btn-outline-secondary" type="button" data-camera-stop disabled>Tắt camera</button>
            <button class="btn btn-outline-primary" type="button" data-camera-next disabled>Quét tiếp</button>
        </div>
        <label class="form-label" for="qr-camera">Camera</label>
        <select id="qr-camera" class="form-select mb-3" data-camera-select disabled><option value="">Camera mặc định</option></select>
        <div id="meal-qr-reader" class="meal-qr-reader" aria-label="Khung quét mã QR"></div>
        <div class="scan-status mt-3" data-scan-result role="status" aria-live="polite">Camera chưa bật. Bạn cũng có thể nhập mã hoặc dùng máy quét ngoài.</div>
        <div class="card border-primary mt-3 d-none" data-scan-identity>
            <div class="card-body d-flex gap-3 align-items-center">
                <img data-identity-photo alt="Ảnh nhân viên" class="rounded border d-none" style="width: 88px; height: 88px; object-fit: cover">
                <div class="flex-grow-1">
                    <div class="fw-bold fs-5" data-identity-name></div>
                    <div class="text-muted" data-identity-meta></div>
                </div>
                <div class="d-flex flex-column gap-2">
                    <button class="btn btn-success" type="button" data-identity-confirm>Xác nhận phát suất</button>
                    <button class="btn btn-outline-secondary" type="button" data-identity-cancel>Không đúng người</button>
                </div>
            </div>
        </div>
        {{-- Không có JavaScript: biểu mẫu gửi tới bước tra cứu, kết quả hiển thị bên dưới để xác nhận. --}}
        <form method="POST" action="{{ route('kitchen.checkins.preview') }}" class="row g-3 align-items-end mt-1" data-qr-checkin-form>
            @csrf
            <input type="hidden" name="method" value="qr">
            <div class="col-md-9"><label class="form-label" for="qr_token">Mã từ máy quét</label><input id="qr_token" name="qr_token" class="form-control" maxlength="100" required autocomplete="off" placeholder="Quét hoặc nhập mã suất ăn"></div>
            <div class="col-md-3"><button class="btn btn-primary w-100" type="submit">Kiểm tra mã</button></div>
        </form>
    </div>
</section>

<section class="card portal-panel kitchen-checkin-card" id="manual-checkin">
    <div class="card-header portal-panel-heading">
        <div class="portal-panel-heading-title">
            <span class="portal-panel-icon"><i class="bi bi-person-vcard"></i></span>
            <span>
                <strong>Check-in thủ công</strong>
                <small>Khi nhân viên không mở được QR hoặc máy quét lỗi nhưng máy Bếp vẫn kết nối. Tìm theo mã hoặc họ tên, đối chiếu danh tính, nhập lý do.</small>
            </span>
        </div>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('kitchen.checkins.preview') }}" class="row g-2 align-items-end mb-3">
            @csrf
            <input type="hidden" name="method" value="manual">
            <div class="col-md-9">
                <label for="employee_code" class="form-label">Mã nhân viên hoặc họ tên</label>
                <input id="employee_code" class="form-control" name="employee_code" value="{{ old('employee_code', request()->query('employee_code')) }}" placeholder="VD: HC000001 hoặc Nguyễn Văn A" autocomplete="off" required>
            </div>
            <div class="col-md-3"><button class="btn btn-outline-primary w-100" type="submit"><i class="bi bi-search me-1"></i>Tìm suất</button></div>
        </form>

        @foreach ($candidates as $candidate)
            <article class="border rounded p-3 mb-2 d-flex flex-wrap gap-3 align-items-start">
                @if (! empty($candidate['photo_url']))
                    <img src="{{ $candidate['photo_url'] }}" alt="Ảnh {{ $candidate['employee_name'] }}" class="rounded border" style="width: 72px; height: 72px; object-fit: cover">
                @else
                    <span class="d-inline-flex align-items-center justify-content-center rounded border bg-light" style="width: 72px; height: 72px"><i class="bi bi-person fs-3"></i></span>
                @endif
                <div class="flex-grow-1">
                    <div class="fw-bold">{{ $candidate['employee_name'] }}</div>
                    <div class="small text-muted">{{ $candidate['employee_code'] }} · {{ $candidate['department'] ?: 'Chưa có phòng ban' }} · Ngày {{ $candidate['serve_date'] }}</div>
                    <span class="badge {{ $candidate['status'] === 'checked_in' ? 'text-bg-success' : 'text-bg-primary' }}">{{ $candidate['status_label'] }}{{ $candidate['checked_at'] ? ' lúc '.$candidate['checked_at'] : '' }}</span>
                </div>
                @if ($candidate['status'] === 'registered')
                    <form method="POST" action="{{ route('kitchen.checkins.store') }}" class="w-100">
                        @csrf
                        @if (isset($candidate['qr_token']))
                            <input type="hidden" name="method" value="qr">
                            <input type="hidden" name="qr_token" value="{{ $candidate['qr_token'] }}">
                        @else
                            <input type="hidden" name="method" value="manual">
                            <input type="hidden" name="meal_id" value="{{ $candidate['id'] }}">
                            <label for="checkin_reason_{{ $candidate['id'] }}" class="form-label">Lý do check-in thủ công</label>
                            <textarea id="checkin_reason_{{ $candidate['id'] }}" class="form-control mb-2" name="reason" maxlength="1000" required placeholder="Ví dụ: điện thoại hết pin, máy quét lỗi">{{ old('reason') }}</textarea>
                        @endif
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="confirmed" value="1" id="confirm_{{ $candidate['id'] }}" required>
                            <label class="form-check-label small" for="confirm_{{ $candidate['id'] }}">Đã đối chiếu đúng người nhận (họ tên, mã nhân viên, phòng ban, ảnh nếu có).</label>
                        </div>
                        <button class="btn btn-success" type="submit"><i class="bi bi-check2-circle me-1"></i>Xác nhận phát suất</button>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
</section>

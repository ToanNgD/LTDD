@extends('layouts.app')

@section('title', 'Tham số hệ thống | QLBA CPC1')

@section('content')
    <div class="admin-page">
        @include('layouts.partials.page-tabs', ['set' => 'service-config'])
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-sliders me-1"></i>Cấu hình hệ thống</span>
                <h1 class="admin-page-title">Cài đặt tham số hệ thống</h1>
                <p class="admin-page-subtitle">Tham số gắn với ngày ăn (hạn đăng ký/chốt, giờ ca, thời gian phát, hạn nhượng) chỉ áp dụng từ ngày hiệu lực đã chọn (từ ngày mai) để không làm sai dữ liệu đã chốt. Tham số khác áp dụng ngay. Hệ thống không cấu hình đơn giá, tiền phạt hay khấu trừ lương.</p>
            </div>
        </header>

        <form method="POST" action="{{ route('admin.settings.update') }}" id="settings-form">
            @csrf
            @method('PUT')
            <input type="hidden" name="confirmed" value="1">
            <div class="row g-4">
                @foreach ($groups as $groupKey => $groupLabel)
                    <div class="col-xl-6">
                        <section class="card admin-panel-card h-100">
                            <div class="card-header admin-panel-heading">
                                <div><span class="admin-panel-icon"><i class="bi bi-gear"></i></span><span><strong>{{ $groupLabel }}</strong></span></div>
                                <button class="btn btn-sm btn-outline-secondary" type="submit" name="restore_defaults" value="{{ $groupKey }}" onclick="return confirm('Khôi phục giá trị mặc định cho nhóm {{ $groupLabel }}?')">Khôi phục mặc định</button>
                            </div>
                            <div class="card-body row g-3">
                                @foreach ($definitions as $key => $definition)
                                    @continue($definition['group'] !== $groupKey)
                                    <div class="col-12">
                                        <label class="form-label" for="setting_{{ $key }}">{{ $definition['label'] }}@if ($definition['date_bound'] ?? false) <span class="badge text-bg-light border">theo ngày ăn</span>@endif</label>
                                        <div class="input-group">
                                            <input class="form-control @error('settings.'.$key) is-invalid @enderror" id="setting_{{ $key }}" name="settings[{{ $key }}]"
                                                   value="{{ old('settings.'.$key, $values[$key]) }}" data-original="{{ $values[$key] }}" data-label="{{ $definition['label'] }}"
                                                   @if ($definition['type'] === 'time') type="time" @elseif ($definition['type'] === 'int') type="number" min="{{ $definition['min'] ?? 1 }}" max="{{ $definition['max'] ?? '' }}" @else type="text" @endif required>
                                            @isset($definition['unit'])<span class="input-group-text">{{ $definition['unit'] }}</span>@endisset
                                        </div>
                                        <div class="form-text">Mặc định: {{ $definition['default'] }}.@isset($definition['help']) {{ $definition['help'] }}@endisset</div>
                                        @error('settings.'.$key)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    </div>
                @endforeach
            </div>

            <section class="card admin-panel-card mt-4">
                <div class="card-body row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="effective_date">Ngày bắt đầu hiệu lực (tham số theo ngày ăn)</label>
                        <input class="form-control" type="date" id="effective_date" name="effective_date" min="{{ today()->addDay()->toDateString() }}" value="{{ old('effective_date', today()->addDay()->toDateString()) }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="reason">Lý do thay đổi</label>
                        <input class="form-control" id="reason" name="reason" maxlength="255" value="{{ old('reason') }}">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button class="btn btn-primary flex-grow-1" type="submit" data-confirm-settings>Lưu cấu hình</button>
                        <button class="btn btn-outline-danger" type="submit" name="restore_defaults" value="all" onclick="return confirm('Khôi phục mặc định toàn bộ tham số?')">Mặc định tất cả</button>
                    </div>
                </div>
            </section>
        </form>

        <div class="row g-4 mt-1">
            <div class="col-lg-6">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-hourglass"></i></span><span><strong>Thay đổi đang chờ hiệu lực</strong></span></div></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($pending as $change)
                            <li class="list-group-item small">{{ $change->setting_key }}: {{ $change->old_value }} → <strong>{{ $change->new_value }}</strong> từ {{ $change->effective_from->format('d/m/Y H:i') }} ({{ $change->changer?->full_name }})</li>
                        @empty
                            <li class="list-group-item small text-muted">Không có thay đổi đang chờ.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-clock-history"></i></span><span><strong>Lịch sử thay đổi</strong></span></div></div>
                    <ul class="list-group list-group-flush">
                        @forelse ($history as $change)
                            <li class="list-group-item small">{{ $change->created_at->format('H:i d/m/Y') }} · {{ $change->changer?->full_name ?: 'Hệ thống' }} · {{ $change->setting_key }}: {{ $change->old_value }} → <strong>{{ $change->new_value }}</strong> (hiệu lực {{ $change->effective_from->format('d/m/Y H:i') }}){{ $change->reason ? ' – '.$change->reason : '' }}</li>
                        @empty
                            <li class="list-group-item small text-muted">Chưa có thay đổi.</li>
                        @endforelse
                    </ul>
                </section>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // UC-2.4 bước 5: hộp thoại xác nhận liệt kê tham số thay đổi (giá trị cũ → giá trị mới).
    document.querySelector('[data-confirm-settings]')?.addEventListener('click', (event) => {
        const changes = [...document.querySelectorAll('#settings-form [data-original]')]
            .filter((input) => input.value !== input.dataset.original)
            .map((input) => `${input.dataset.label}: ${input.dataset.original} → ${input.value}`);
        if (!changes.length) {
            if (!confirm('Không có tham số nào thay đổi. Vẫn gửi?')) event.preventDefault();
            return;
        }
        if (!confirm('Xác nhận lưu các thay đổi:\n' + changes.join('\n'))) event.preventDefault();
    });
</script>
@endpush

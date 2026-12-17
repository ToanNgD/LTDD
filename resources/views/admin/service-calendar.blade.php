@extends('layouts.app')

@section('title', 'Lịch phục vụ | QLBA CPC1')

@section('content')
    @php
        $weekdayNames = [1 => 'Thứ Hai', 2 => 'Thứ Ba', 3 => 'Thứ Tư', 4 => 'Thứ Năm', 5 => 'Thứ Sáu', 6 => 'Thứ Bảy', 7 => 'Chủ nhật'];
        $firstDay = $days->first()['date'];
        $leading = $firstDay->dayOfWeekIso - 1;
    @endphp
    <div class="admin-page">
        @include('layouts.partials.page-tabs', ['set' => 'service-config'])
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-calendar3 me-1"></i>Cấu hình hệ thống</span>
                <h1 class="admin-page-title">Cấu hình lịch phục vụ</h1>
                <p class="admin-page-subtitle">Mặc định phục vụ Thứ Hai – Thứ Bảy, nghỉ Chủ nhật. Chỉ thay đổi ngày/ca chưa diễn ra. Chuyển sang Không phục vụ sẽ hủy suất Đã đăng ký (không tính phạt), đóng yêu cầu nhượng/chờ và thông báo người bị ảnh hưởng; số đã chốt và lịch sử được giữ nguyên.</p>
            </div>
            <div class="d-flex gap-2 align-items-center">
                <a class="btn btn-outline-secondary" href="{{ route('admin.service-calendar.index', ['month' => $month->copy()->subMonth()->format('Y-m')]) }}"><i class="bi bi-chevron-left"></i></a>
                <strong>Tháng {{ $month->format('m/Y') }}</strong>
                <a class="btn btn-outline-secondary" href="{{ route('admin.service-calendar.index', ['month' => $month->copy()->addMonth()->format('Y-m')]) }}"><i class="bi bi-chevron-right"></i></a>
            </div>
        </header>

        <section class="card admin-panel-card mb-4">
            <div class="card-body">
                <div class="d-grid" style="grid-template-columns: repeat(7, minmax(0, 1fr)); gap: .5rem">
                    @foreach ($weekdayNames as $name)
                        <div class="small fw-semibold text-muted text-center">{{ $name }}</div>
                    @endforeach
                    @for ($i = 0; $i < $leading; $i++)
                        <div></div>
                    @endfor
                    @foreach ($days as $day)
                        <div class="border rounded p-2 {{ $day['open'] ? 'bg-white' : 'bg-light' }} {{ $day['date']->isToday() ? 'border-primary border-2' : '' }}">
                            <div class="d-flex justify-content-between"><strong>{{ $day['date']->format('d') }}</strong>@if ($day['custom'])<i class="bi bi-pencil-fill small text-primary" title="Có cấu hình riêng"></i>@endif</div>
                            <span class="badge {{ $day['open'] ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $day['open'] ? 'Phục vụ' : 'Không phục vụ' }}</span>
                            <div class="small text-muted mt-1">{{ $day['registered'] }} suất{{ $day['planned'] !== null ? ' · chốt '.$day['planned'] : '' }}</div>
                            @if ($day['note'])<div class="small text-truncate" title="{{ $day['note'] }}">{{ $day['note'] }}</div>@endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>

        <div class="row g-4">
            <div class="col-lg-6">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-calendar-range"></i></span><span><strong>Cấu hình theo ngày / khoảng ngày</strong></span></div></div>
                    <form class="card-body row g-3" method="POST" action="{{ route('admin.service-calendar.update') }}" onsubmit="return confirm('Lưu cấu hình lịch phục vụ? Nếu chuyển sang Không phục vụ, các suất Đã đăng ký của những ngày này sẽ bị hủy và người dùng được thông báo.')">
                        @csrf
                        <input type="hidden" name="mode" value="range">
                        <input type="hidden" name="confirmed" value="1">
                        <div class="col-md-6"><label class="form-label" for="range_from">Từ ngày</label><input class="form-control" type="date" id="range_from" name="date_from" min="{{ today()->toDateString() }}" value="{{ old('date_from') }}" required></div>
                        <div class="col-md-6"><label class="form-label" for="range_to">Đến ngày</label><input class="form-control" type="date" id="range_to" name="date_to" min="{{ today()->toDateString() }}" value="{{ old('date_to') }}"></div>
                        <div class="col-12">
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="is_open" id="range_open" value="1" checked><label class="form-check-label" for="range_open">Phục vụ (mở đăng ký, lập thực đơn)</label></div>
                            <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="is_open" id="range_closed" value="0"><label class="form-check-label" for="range_closed">Không phục vụ</label></div>
                        </div>
                        <div class="col-12"><label class="form-label" for="range_note">Ghi chú / lý do <span class="text-muted fw-normal">(bắt buộc khi đóng ngày đã có suất)</span></label><input class="form-control" id="range_note" name="note" maxlength="255" value="{{ old('note') }}" placeholder="VD: Nghỉ lễ, Bảo trì bếp, Làm bù Chủ nhật"></div>
                        <div class="col-12"><button class="btn btn-primary" type="submit">Lưu cấu hình</button></div>
                    </form>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="card admin-panel-card h-100">
                    <div class="card-header admin-panel-heading"><div><span class="admin-panel-icon"><i class="bi bi-arrow-repeat"></i></span><span><strong>Thiết lập nhanh theo thứ trong tuần</strong></span></div></div>
                    <form class="card-body row g-3" method="POST" action="{{ route('admin.service-calendar.update') }}" onsubmit="return confirm('Áp dụng lịch theo thứ cho khoảng ngày đã chọn?')">
                        @csrf
                        <input type="hidden" name="mode" value="weekly">
                        <input type="hidden" name="confirmed" value="1">
                        <div class="col-md-6"><label class="form-label" for="weekly_from">Từ ngày</label><input class="form-control" type="date" id="weekly_from" name="date_from" min="{{ today()->toDateString() }}" required></div>
                        <div class="col-md-6"><label class="form-label" for="weekly_to">Đến ngày</label><input class="form-control" type="date" id="weekly_to" name="date_to" min="{{ today()->toDateString() }}" required></div>
                        <div class="col-12">
                            <span class="form-label d-block">Các thứ phục vụ</span>
                            @foreach ($weekdayNames as $number => $name)
                                <div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="open_weekdays[]" id="weekday_{{ $number }}" value="{{ $number }}" @checked($number <= 6)><label class="form-check-label" for="weekday_{{ $number }}">{{ $name }}</label></div>
                            @endforeach
                        </div>
                        <div class="col-12"><label class="form-label" for="weekly_note">Lý do cho các ngày không phục vụ</label><input class="form-control" id="weekly_note" name="note" maxlength="255" placeholder="VD: Nghỉ Chủ nhật"></div>
                        <div class="col-12"><button class="btn btn-outline-primary" type="submit">Áp dụng</button></div>
                    </form>
                </section>
            </div>
        </div>
    </div>
@endsection

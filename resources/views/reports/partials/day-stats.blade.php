{{--
    TKE01, TKE05, TKE07: số liệu một ngày; trước hạn chốt là Tạm tính, sau hạn chốt là Số chốt nấu.
    $collapsible = true: thu gọn/mở rộng được; $collapsed = true: mặc định thu gọn.
--}}
@php
    $compact = $compact ?? false;
    $collapsible = $collapsible ?? false;
    $collapsed = $collapsed ?? false;
    $bodyId = 'day-stats-'.$stats['date']->format('Ymd').'-'.\Illuminate\Support\Str::slug($title);
@endphp
<section class="card portal-panel day-stats-panel mb-3" aria-label="{{ $title }}">
    <div class="card-header portal-panel-heading">
        <div class="portal-panel-heading-title">
            <span class="portal-panel-icon"><i class="bi bi-clipboard-data"></i></span>
            <span>
                <strong>{{ $title }} · {{ $stats['date']->format('d/m/Y') }}</strong>
                <small>Cập nhật lúc {{ $stats['updated_at']->format('H:i:s d/m/Y') }} (đã đồng bộ trạng thái theo thời gian)</small>
            </span>
        </div>
        @if (! $stats['is_open'])
            <span class="badge text-bg-secondary">Không phục vụ ({{ $stats['closed_reason'] }})</span>
        @elseif ($stats['is_locked'])
            <span class="badge text-bg-primary">Số chốt: {{ number_format($stats['locked_count']) }}</span>
        @else
            <span class="badge text-bg-warning">Tạm tính: {{ number_format($stats['provisional']) }} (chốt lúc {{ $stats['cutoff_at']->format('H:i') }})</span>
        @endif
        @if ($collapsible && ! $compact)
            <button class="btn btn-sm btn-outline-secondary day-stats-toggle {{ $collapsed ? 'collapsed' : '' }}" type="button" data-bs-toggle="collapse" data-bs-target="#{{ $bodyId }}" aria-expanded="{{ $collapsed ? 'false' : 'true' }}" aria-controls="{{ $bodyId }}">
                <span class="day-stats-toggle-open">Thu gọn</span><span class="day-stats-toggle-closed">Mở rộng</span><i class="bi bi-chevron-down ms-1"></i>
            </button>
        @endif
    </div>
    @unless ($compact)
        <div class="card-body {{ $collapsible ? 'collapse' : '' }} {{ $collapsible && ! $collapsed ? 'show' : '' }}" id="{{ $bodyId }}">
            <div class="portal-kpi-grid day-stats-grid">
                @foreach ([
                    ['label' => $stats['is_locked'] ? 'Số chốt nấu' : 'Tạm tính', 'value' => $stats['is_locked'] ? $stats['locked_count'] : $stats['provisional'], 'icon' => 'bi-people-fill', 'color' => 'teal'],
                    ['label' => 'Đang chờ nhận', 'value' => $stats['pending'], 'icon' => 'bi-hourglass-split', 'color' => 'amber'],
                    ['label' => 'Đã nhận', 'value' => $stats['checked_in'], 'icon' => 'bi-person-check-fill', 'color' => 'green'],
                    ['label' => 'No-show hiện tại', 'value' => $stats['no_show'], 'icon' => 'bi-person-x-fill', 'color' => 'red'],
                    ['label' => 'Hủy sau chốt', 'value' => $stats['cancelled_after'], 'icon' => 'bi-x-octagon', 'color' => 'slate'],
                ] as $stat)
                    <article class="portal-kpi-card portal-kpi-{{ $stat['color'] }}">
                        <span class="portal-kpi-icon"><i class="bi {{ $stat['icon'] }}"></i></span>
                        <span class="portal-kpi-copy">
                            <span class="portal-kpi-label">{{ $stat['label'] }}</span>
                            <span class="portal-kpi-value">{{ number_format((int) $stat['value']) }}</span>
                        </span>
                    </article>
                @endforeach
            </div>
            <p class="small text-muted mt-2 mb-0">
                Hủy trước chốt: {{ $stats['cancelled_before'] }} · Giao dịch nhượng đã hoàn tất: {{ $stats['transfers'] }} · Lượt ghi đè No-show: {{ $stats['overrides'] }} (thống kê riêng, không cộng thêm suất).
                @if ($stats['is_locked'])
                    Số chốt = đang chờ nhận + đã nhận + No-show + hủy sau chốt{{ $stats['locked_saved_at'] ? '; lưu lúc '.$stats['locked_saved_at']->format('H:i:s d/m') : '' }}.
                @endif
            </p>
        </div>
    @endunless
</section>

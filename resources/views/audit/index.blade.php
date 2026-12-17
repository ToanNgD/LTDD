@extends('layouts.app')

@section('title', ($adminView ? 'Nhật ký hệ thống' : 'Nhật ký hoạt động').' | QLBA CPC1')

@section('content')
    @php
        $resultLabels = ['success' => 'Thành công', 'failed' => 'Thất bại', 'blocked' => 'Bị chặn'];
        $resultClasses = ['success' => 'text-bg-success', 'failed' => 'text-bg-warning', 'blocked' => 'text-bg-danger'];
        $route = $adminView ? route('admin.audit-logs.index') : route('account.activity');
    @endphp
    <div class="admin-page">
        <header class="admin-page-header">
            <div>
                <span class="admin-eyebrow"><i class="bi bi-journal-text me-1"></i>{{ $adminView ? 'Giám sát' : 'Tài khoản của tôi' }}</span>
                <h1 class="admin-page-title">{{ $adminView ? 'Nhật ký nghiệp vụ hệ thống' : 'Nhật ký hoạt động cá nhân' }}</h1>
                <p class="admin-page-subtitle">{{ $adminView ? 'Xem và lọc nhật ký để giám sát. Nhật ký không được sửa hoặc xóa qua giao diện.' : 'Chỉ hiển thị hoạt động của chính tài khoản. Không hiển thị mật khẩu hay mã OTP.' }}</p>
            </div>
            @unless ($adminView)
                <div class="d-flex gap-2"><a class="btn btn-outline-primary" href="{{ route('password.change.show') }}"><i class="bi bi-key me-1"></i>Đổi mật khẩu</a></div>
            @endunless
        </header>

        <form class="list-filter-bar admin-panel-card mb-3" method="GET" action="{{ $route }}">
            <div><label class="form-label" for="log_from">Từ ngày</label><input class="form-control" type="date" id="log_from" name="from" value="{{ $filters['from'] ?? '' }}"></div>
            <div><label class="form-label" for="log_to">Đến ngày</label><input class="form-control" type="date" id="log_to" name="to" value="{{ $filters['to'] ?? '' }}"></div>
            <div>
                <label class="form-label" for="log_group">Loại hoạt động</label>
                <select class="form-select" id="log_group" name="group">
                    <option value="">Tất cả</option>
                    @foreach ($groups as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['group'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="form-label" for="log_result">Kết quả</label>
                <select class="form-select" id="log_result" name="result">
                    <option value="">Tất cả</option>
                    @foreach ($resultLabels as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['result'] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if ($adminView)
                <div><label class="form-label" for="log_actor">Người thực hiện</label><input class="form-control" id="log_actor" name="actor" value="{{ $filters['actor'] ?? '' }}" maxlength="100" placeholder="Mã NV, tên, email"></div>
                <div><label class="form-label" for="log_entity">Đối tượng</label><input class="form-control" id="log_entity" name="entity_type" value="{{ $filters['entity_type'] ?? '' }}" maxlength="60" placeholder="VD: meal_registration"></div>
            @endif
            <button class="btn btn-primary" type="submit"><i class="bi bi-search me-1"></i>Tìm kiếm</button>
            <a class="btn btn-outline-secondary" href="{{ $route }}">Đặt lại</a>
        </form>

        <section class="card admin-panel-card">
            <div class="table-responsive">
                <table class="table admin-table align-middle mb-0">
                    <thead><tr><th>Thời điểm</th>@if ($adminView)<th>Người thực hiện</th>@endif<th>Hoạt động</th><th>Nội dung</th><th>Thiết bị / IP</th><th>Kết quả</th><th></th></tr></thead>
                    <tbody>
                    @forelse ($logs as $log)
                        @php
                            $result = \App\Services\AuditLogService::resultOf($log->action);
                            $client = $log->after_data['_client'] ?? null;
                            $before = collect($log->before_data ?? [])->except('_client');
                            $after = collect($log->after_data ?? [])->except('_client');
                        @endphp
                        <tr>
                            <td class="text-nowrap">{{ $log->created_at?->format('H:i:s d/m/Y') }}</td>
                            @if ($adminView)<td>{{ $log->actor?->full_name ?: 'Hệ thống' }}<small class="d-block text-muted">{{ $log->actor?->employee_code }}</small></td>@endif
                            <td><code>{{ $log->action }}</code><small class="d-block text-muted">{{ $log->entity_type }} #{{ $log->entity_id }}</small></td>
                            <td>{{ $log->note }}</td>
                            <td class="small text-muted">{{ $client['ip'] ?? '—' }}<span class="d-block text-truncate" style="max-width: 180px" title="{{ $client['agent'] ?? '' }}">{{ $client['agent'] ?? '' }}</span></td>
                            <td><span class="badge {{ $resultClasses[$result] }}">{{ $resultLabels[$result] }}</span></td>
                            <td>
                                @if ($before->isNotEmpty() || $after->isNotEmpty())
                                    <details><summary class="small">Chi tiết</summary>
                                        <div class="small"><strong>Trước:</strong> <code>{{ $before->toJson(JSON_UNESCAPED_UNICODE) }}</code></div>
                                        <div class="small"><strong>Sau:</strong> <code>{{ $after->toJson(JSON_UNESCAPED_UNICODE) }}</code></div>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $adminView ? 7 : 6 }}" class="admin-empty-cell"><i class="bi bi-journal-x"></i><span>Không tìm thấy nhật ký hoạt động phù hợp.</span></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
            <div class="admin-user-pagination">{{ $logs->links('pagination::bootstrap-5') }}</div>
        </section>
    </div>
@endsection

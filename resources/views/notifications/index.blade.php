@extends('layouts.app')

@section('title', 'Hộp thông báo | QLBA CPC1')

@section('content')
    @php
        $isKitchen = auth()->user()?->hasRole('kitchen_staff');
    @endphp

    <div class="portal-page {{ $isKitchen ? 'portal-page--kitchen' : '' }}" data-list-filter>
        @include('layouts.partials.page-tabs', ['set' => 'account'])
        <header class="portal-header">
            <div class="portal-header-main">
                <div class="portal-header-avatar">
                    <i class="bi bi-bell"></i>
                </div>
                <div>
                    <span class="portal-eyebrow"><i class="bi bi-envelope-open me-1"></i>Hộp thông báo</span>
                    <h1 class="portal-title">Thông báo</h1>
                    <p class="portal-subtitle">Thông báo mới nhất về suất ăn và các việc cần xử lý.</p>
                </div>
            </div>
            <div class="portal-header-actions">
                <span class="portal-status-pill {{ $unreadCount > 0 ? 'portal-status-pill--warn' : 'portal-status-pill--ok' }}">
                    <i class="bi {{ $unreadCount > 0 ? 'bi-bell-fill' : 'bi-check2-all' }}"></i>
                    <span>{{ $unreadCount > 0 ? $unreadCount.' chưa đọc' : 'Đã đọc tất cả' }}</span>
                </span>
                @if ($unreadCount > 0)
                    <form method="post" action="{{ route('notifications.read') }}">
                        @csrf
                        <button class="btn btn-primary" type="submit"><i class="bi bi-check2-all me-1"></i>Đánh dấu tất cả đã đọc</button>
                    </form>
                @endif
                <a class="btn btn-outline-secondary" href="{{ route('dashboard') }}">
                    <i class="bi bi-arrow-left me-1"></i>Bảng điều khiển
                </a>
            </div>
        </header>

        <div class="list-filter-bar card portal-panel mb-3">
            <div class="flex-grow-1">
                <label class="form-label" for="menu_notification_search">Tìm thông báo</label>
                <input class="form-control" id="menu_notification_search" type="search" maxlength="100" placeholder="Tiêu đề hoặc nội dung" data-filter-control="search">
            </div>
            <div>
                <label class="form-label" for="menu_notification_status">Trạng thái đọc</label>
                <select class="form-select" id="menu_notification_status" data-filter-control="read">
                    <option value="all">Tất cả</option>
                    <option value="unread">Chưa đọc</option>
                    <option value="read">Đã đọc</option>
                </select>
            </div>
        </div>

        <section class="card portal-panel">
            <div class="card-header portal-panel-heading">
                <div class="portal-panel-heading-title">
                    <span class="portal-panel-icon"><i class="bi bi-card-text"></i></span>
                    <span>
                        <strong>Danh sách thông báo</strong>
                        <small>Tổng cộng {{ $notifications->count() }} thông báo</small>
                    </span>
                </div>
            </div>
            <div class="list-group list-group-flush">
                @forelse ($notifications as $notification)
                    <form method="POST" action="{{ route('notifications.open') }}" class="list-group-item p-0 {{ $notification->is_read ? '' : 'bg-primary-subtle bg-opacity-25' }}" data-filter-item data-filter-read="{{ $notification->is_read ? 'read' : 'unread' }}">
                        @csrf
                        <input type="hidden" name="notification_id" value="{{ $notification->id }}">
                        <button type="submit" class="notification-inbox-link w-100 border-0 bg-transparent p-3 text-start" data-notification-detail data-read-url="{{ route('notifications.read') }}" data-title="{{ $notification->title }}" data-message="{{ $notification->message }}" data-created-at="{{ $notification->created_at?->format('d/m/Y H:i') }}">
                            <span class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                <span>
                                    <span class="d-flex align-items-center gap-2 mb-1">
                                        @if (! $notification->is_read)
                                            <span class="badge rounded-pill text-bg-primary">Mới</span>
                                        @else
                                            <span class="badge rounded-pill text-bg-light border">Đã đọc</span>
                                        @endif
                                        <strong class="text-dark">{{ $notification->title }}</strong>
                                    </span>
                                    <span class="d-block text-secondary pre-line">{{ $notification->message }}</span>
                                </span>
                                <span class="d-flex flex-column align-items-end gap-2">
                                    <time class="small text-muted text-nowrap">{{ $notification->created_at?->format('d/m/Y H:i') }}</time>
                                    <span class="small text-primary"><i class="bi bi-arrow-up-right me-1"></i>Mở nội dung</span>
                                </span>
                            </span>
                        </button>
                    </form>
                @empty
                    <div class="list-group-item">
                        <div class="portal-empty-state">
                            <i class="bi bi-bell-slash"></i>
                            <strong>Không có thông báo</strong>
                            <span class="small">Các thông báo liên quan đến suất ăn, thực đơn và phản hồi sẽ hiển thị tại đây.</span>
                        </div>
                    </div>
                @endforelse
            </div>
        </section>
    </div>
@endsection

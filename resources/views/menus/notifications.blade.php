@extends('layouts.app')

@section('title', 'Thông báo thực đơn | QLBA CPC1')

@section('content')
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">Thông báo thực đơn</h1>
    <form method="post" action="{{ route('menu-notifications.read') }}">@csrf<button class="btn btn-outline-primary btn-sm">Đánh dấu tất cả đã đọc</button></form>
</div>
<div class="list-group">
@forelse ($notifications as $notification)
    <article class="list-group-item {{ $notification->is_read ? '' : 'list-group-item-primary' }}">
        <div class="d-flex justify-content-between"><strong>{{ $notification->title }}</strong><small>{{ $notification->created_at?->format('d/m/Y H:i') }}</small></div>
        <p class="mb-2">{{ $notification->message }}</p>
        @if (! $notification->is_read)
            <form method="post" action="{{ route('menu-notifications.read') }}">@csrf<input type="hidden" name="notification_id" value="{{ $notification->id }}"><button class="btn btn-sm btn-outline-secondary">Đánh dấu đã đọc</button></form>
        @endif
    </article>
@empty
    <div class="list-group-item text-secondary">Không có thông báo.</div>
@endforelse
</div>
@endsection

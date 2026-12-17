{{-- Thanh tab chuyển giữa các trang đã gộp chung một mục ở menu bên trái. Dùng: @include('layouts.partials.page-tabs', ['set' => 'my-meals']) --}}
@php($pageTabs = \App\Support\PageTabs::for($set, auth()->user()))
@if ($pageTabs !== [])
    <nav class="page-tabs" aria-label="{{ $label ?? 'Chuyển trang trong mục' }}">
        @foreach ($pageTabs as $pageTab)
            <a class="page-tab {{ $pageTab['active'] ? 'active' : '' }}" href="{{ $pageTab['href'] }}" @if ($pageTab['active']) aria-current="page" @endif>
                <i class="bi {{ $pageTab['icon'] }}" aria-hidden="true"></i><span>{{ $pageTab['label'] }}</span>
            </a>
        @endforeach
    </nav>
@endif

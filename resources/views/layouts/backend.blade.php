<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    {{-- Đặt trước khi tải CSS để trang không chớp nền sáng. --}}
    <script>try { if (localStorage.getItem('ap_theme') === 'dark') document.documentElement.setAttribute('data-theme', 'dark'); } catch (e) {}</script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @auth<meta name="user-id" content="{{ auth()->id() }}">@endauth
    @if(config('webpush.vapid.public_key'))
    <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
    @endif
    <title>@yield('title', 'Trang chủ') — {{ config('app.name', 'AdminPanel') }}</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'], 'build/backend')

    @stack('styles')
</head>
<body>

<div class="sidebar-overlay" id="sidebarOverlay"></div>

<div class="admin-shell">
    @include('layouts.partials.sidebar')
    <div class="main-area" id="mainArea">
        @include('layouts.partials.header')
        <main class="page-content">
            @section('breadcrumb')
                <x-breadcrumb />
            @show
            @if(session('consent_link'))
            <div class="alert alert-warning py-2 px-4 mb-4 text-sm flex justify-between"><span>Cần phiếu đồng ý Bản sao số cho đúng dòng hồ sơ này.</span><a href="{{ session('consent_link') }}" class="btn btn-sm">Ghi phiếu</a></div>
            @endif
            @yield('content')
        </main>
        @include('layouts.partials.footer')
    </div>
</div>

@if(session('success'))
<script>document.addEventListener('DOMContentLoaded',()=>window.Toast?.success(@js(session('success'))))</script>
@endif
@if(session('error'))
<script>document.addEventListener('DOMContentLoaded',()=>window.Toast?.error(@js(session('error'))))</script>
@endif

@stack('scripts')
</body>
</html>

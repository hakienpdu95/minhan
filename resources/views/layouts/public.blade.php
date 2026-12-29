<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="light">
<head>
    <meta charset="UTF-8">
    {{-- Đặt trước khi tải CSS để trang không chớp nền sáng. --}}
    <script>try { if (localStorage.getItem('ap_theme') === 'dark') document.documentElement.setAttribute('data-theme', 'dark'); } catch (e) {}</script>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css'], 'build/backend')
</head>
<body class="bg-base-200 text-base-content min-h-screen">
    <header class="bg-base-100 border-b border-base-300">
        <div class="max-w-5xl mx-auto px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <span class="font-bold">{{ config('app.name') }}</span>
            <nav class="flex items-center gap-2">
                @yield('nav')
                <button type="button" class="btn btn-ghost btn-sm" id="publicTheme">Đổi nền</button>
            </nav>
        </div>
    </header>
    <main class="max-w-5xl mx-auto px-4 py-6">@yield('content')</main>
    <script>
        document.getElementById('publicTheme').addEventListener('click', () => {
            const next = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', next);
            try { localStorage.setItem('ap_theme', next); } catch (e) {}
        });
    </script>
</body>
</html>

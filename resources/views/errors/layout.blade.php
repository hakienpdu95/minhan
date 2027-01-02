{{-- Đứng riêng, không dùng bố cục chung: phải hiện được cả khi CSDL hoặc phiên đăng nhập đang hỏng. --}}
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }}</title>
    <style>
        :root { color-scheme: light dark; --bg: #f5f6f8; --card: #fff; --text: #1f2937; --muted: #4b5563; --line: #d5d9e0; --main: #1d4ed8; --on-main: #fff; }
        @media (prefers-color-scheme: dark) { :root { --bg: #14171c; --card: #1d2127; --text: #e6e8eb; --muted: #aeb4bd; --line: #3a404a; --main: #93b4ff; --on-main: #10203f; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: var(--bg); color: var(--text); font: 1rem/1.6 system-ui, "Segoe UI", Roboto, Arial, sans-serif; }
        main { width: 100%; max-width: 32rem; background: var(--card); border: 1px solid var(--line); border-radius: .75rem; padding: 2rem; }
        h1 { margin: 0 0 .5rem; font-size: 1.375rem; line-height: 1.35; }
        p { margin: 0 0 .75rem; color: var(--muted); overflow-wrap: anywhere; }
        .actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1.5rem; }
        .actions a { padding: .55rem 1rem; border: 1px solid var(--line); border-radius: .5rem; color: inherit; text-decoration: none; font-weight: 500; }
        .actions a.main { background: var(--main); border-color: var(--main); color: var(--on-main); }
        .actions a:focus-visible { outline: 3px solid var(--main); outline-offset: 2px; }
        small { display: block; margin-top: 1.25rem; color: var(--muted); }
    </style>
</head>
<body>
<main>
    <h1>{{ $title }}</h1>
    @foreach ((array) $lines as $line)<p>{{ $line }}</p>@endforeach
    @php
        // Chỉ quay lại trang trong chính hệ thống này, và không quay lại đúng trang vừa lỗi.
        $back = (string) request()->headers->get('referer');
        $back = str_starts_with($back, request()->getSchemeAndHttpHost() . '/') && rtrim($back, '/') !== rtrim(request()->fullUrl(), '/') ? $back : null;
    @endphp
    <div class="actions">
        <a class="main" href="{{ url('/dashboard') }}">Quay về trang chủ</a>
        @if ($back)<a href="{{ $back }}">Trang trước</a>@endif
    </div>
    <small>Mã lỗi {{ $code }}</small>
</main>
</body>
</html>

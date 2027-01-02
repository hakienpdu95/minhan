{{-- Nhóm, thứ tự và điều kiện hiện nằm ở config/navigation.php --}}
<aside class="sidebar" id="sidebar">
    <div class="brand">
        <div class="brand-logo">
            <img src="{{ asset('logo.png') }}" alt="{{ config('app.name') }}" class="brand-logo-img">
        </div>
    </div>

    <nav class="nav-wrap">
        @foreach (\App\Support\Navigation::groups(auth()->user()) as $group)
        @if ($group['collapsed'])
        <details class="nav-section" style="margin-top:16px;" @if (collect($group['items'])->contains('active', true)) open @endif>
        <summary title="{{ $group['label'] }}" class="section-title flex items-center justify-between cursor-pointer">{{ $group['label'] }}<svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg></summary>
        @else
        <p class="section-title" @if (! $loop->first) style="margin-top:16px;" @endif>{{ $group['label'] }}</p>
        @endif
        <div class="nav-group">
            @foreach ($group['items'] as $item)
            @if ($item['children'])
            <details @if ($item['active']) open @endif>
                <summary class="nav-summary {{ $item['active'] ? 'active' : '' }}">
                    <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}"/></svg>
                    <span class="nav-label">{{ $item['label'] }}</span>
                    <svg class="nav-arrow" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="m9 18 6-6-6-6"/></svg>
                </summary>
                <div class="sub-menu">
                    @foreach ($item['children'] as $child)
                    <a href="{{ route($child['route']) }}" class="sub-link {{ request()->routeIs($child['route']) ? 'active' : '' }}">{{ $child['label'] }}</a>
                    @endforeach
                </div>
            </details>
            @else
            <a href="{{ route($item['route']) }}" class="nav-link {{ $item['active'] ? 'active' : '' }}">
                <svg class="nav-icon" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}"/></svg>
                <span class="nav-label">{{ $item['label'] }}</span>
            </a>
            @endif
            @endforeach
        </div>
        @if ($group['collapsed'])</details>@endif
        @endforeach
    </nav>
</aside>

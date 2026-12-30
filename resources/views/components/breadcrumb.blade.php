@php
    // Trang đặt tên riêng bằng @section('crumb', $tên); nội dung section đã được mã hóa HTML sẵn.
    $name   = trim($__env->yieldContent('crumb'));
    $crumbs = app(\App\Support\Breadcrumbs::class)->generate($name === '' ? null : new \Illuminate\Support\HtmlString($name));
@endphp

{{-- Only render when there is more than just the home crumb --}}
@if(count($crumbs) > 1)
<nav aria-label="Đường dẫn trang" class="breadcrumbs text-sm pt-4 pb-0">
    <ul>
        @foreach($crumbs as $crumb)
            @if($crumb['active'])
                <li class="font-medium text-base-content" aria-current="page">
                    {{ $crumb['label'] }}
                </li>
            @elseif($crumb['url'])
                <li>
                    <a href="{{ $crumb['url'] }}" class="hover:text-primary transition-colors">
                        {{ $crumb['label'] }}
                    </a>
                </li>
            @else
                <li class="text-base-content/70 max-sm:hidden">{{ $crumb['label'] }}</li>
            @endif
        @endforeach
    </ul>
</nav>
@endif

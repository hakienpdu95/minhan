{{-- Quy trình một kỳ số liệu; bước mờ là bước người khác làm. --}}
<nav aria-label="Quy trình thu thập số liệu" class="mt-3 mb-5 overflow-x-auto">
    <ol class="flex items-center gap-1 text-xs whitespace-nowrap">
        @foreach (\App\Support\Navigation::steps(auth()->user()) as $step)
        <li class="flex items-center gap-1">
            @if ($step['url'])
            <a href="{{ $step['url'] }}" @if ($step['active']) aria-current="step" @endif class="px-2.5 py-1 rounded-full border {{ $step['active'] ? 'bg-primary text-primary-content border-primary font-semibold' : 'border-base-300 bg-base-100 hover:border-primary' }}">{{ $loop->iteration }}. {{ $step['label'] }}</a>
            @else
            <span class="px-2.5 py-1 rounded-full border border-dashed border-base-300 text-base-content/50" title="Bước này do vai trò khác thực hiện">{{ $loop->iteration }}. {{ $step['label'] }}</span>
            @endif
            @unless ($loop->last)<span aria-hidden="true" class="text-base-content/30">→</span>@endunless
        </li>
        @endforeach
    </ol>
</nav>

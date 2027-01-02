@props(['steps'])
{{-- Các bước của một quy trình: label, url (null = người khác làm), active, hint, todo và who (ai làm, không bắt buộc). Chấm vàng là còn việc của người đang xem. --}}
<ol class="flex overflow-x-auto p-2 text-sm" x-data x-init="$el.scrollLeft = ($el.querySelector('[aria-current]')?.offsetLeft ?? 0) - $el.offsetLeft - 40">
    @foreach ($steps as $step)
    <li class="flex-1 min-w-32 shrink-0">
        <{{ $step['url'] ? 'a' : 'span' }} @if ($step['url']) href="{{ $step['url'] }}" @if ($step['who'] ?? null) title="{{ $step['who'] }}" @endif @else title="Bước này do vai trò khác thực hiện" @endif @if ($step['active']) aria-current="step" @endif
            class="block h-full rounded-lg px-2 py-1.5 {{ $step['active'] ? 'bg-primary/10' : ($step['url'] ? 'hover:bg-base-200' : '') }}">
            <span class="block {{ $step['active'] ? 'font-medium text-primary' : ($step['url'] ? 'font-medium' : 'text-base-content/60') }}">{{ $loop->iteration }}. {{ $step['label'] }}</span>
            @if ($step['hint'])<span class="flex items-baseline gap-1.5 text-xs text-base-content/70">@if ($step['todo'])<span class="size-2 shrink-0 rounded-full bg-warning" title="Còn việc"></span>@endif{{ $step['hint'] }}</span>@endif
            @if (! $step['url'] && ($step['who'] ?? null))<span class="block text-xs text-base-content/70">{{ $step['who'] }}</span>@endif
        </{{ $step['url'] ? 'a' : 'span' }}>
    </li>
    @endforeach
</ol>

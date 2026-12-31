{{-- Phiếu của đợt chia theo tình trạng. Cần $progress. --}}
@php
    $parts = array_filter([
        ['Đã chốt', $progress->completed, 'bg-success'],
        ['Chờ chốt', $progress->waiting, 'bg-warning'],
        ['Chưa nộp', $progress->open - $progress->overdue, 'bg-base-300'],
        ['Quá hạn', $progress->overdue, 'bg-error'],
    ], fn ($part) => $part[1] > 0);
@endphp
@if ($progress->total && ! $progress->isFinished())
<div class="flex h-2 rounded-full overflow-hidden gap-0.5" aria-hidden="true">
    @foreach ($parts as [$name, $count, $color])<span class="{{ $color }}" style="flex: {{ $count }}"></span>@endforeach
</div>
<ul class="flex flex-wrap gap-x-4 gap-y-1 mt-1.5 text-xs">
    @foreach ($parts as [$name, $count, $color])<li class="flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-full {{ $color }}" aria-hidden="true"></span>{{ $name }}: <strong>{{ $count }}</strong></li>@endforeach
</ul>
@endif

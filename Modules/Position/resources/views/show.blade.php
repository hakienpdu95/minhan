@extends('layouts.backend')
@section('title', $position->title)

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('backend.positions.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Position Directory</a>

    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
        <div>
            <div class="flex items-center gap-2 mb-1">
                <h1 class="text-2xl font-bold text-base-content">{{ $position->title }}</h1>
                <span class="badge {{ $position->status->badgeClass() }}">{{ $position->status->label() }}</span>
            </div>
            <p class="text-sm text-base-content/50 font-mono">{{ $position->code }}</p>
        </div>
        <div class="flex items-center gap-2">
            @can('update', $position)
            <a href="{{ route('backend.positions.edit', $position) }}" class="btn btn-ghost btn-sm">Sửa</a>
            @endcan
            @can('delete', $position)
            @if($position->status->value !== 'archived')
            <form method="POST" action="{{ route('backend.positions.destroy', $position) }}"
                  onsubmit="return confirm('Lưu trữ vị trí này?{{ $impact['blocked'] ? ' CẢNH BÁO: còn ' . $impact['active_subordinates'] . ' vị trí báo cáo trực tiếp đang active, hệ thống sẽ chặn.' : '' }}')">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-error btn-sm btn-outline">Lưu trữ</button>
            </form>
            @endif
            @endcan
        </div>
    </div>

    @if($impact['blocked'])
    <div class="alert alert-warning mb-4 text-sm">
        ⚠ Còn <strong>{{ $impact['active_subordinates'] }}</strong> vị trí báo cáo trực tiếp đang active — không thể lưu trữ vị trí này cho đến khi chuyển quản lý cho các vị trí đó (SRS01-BR-007).
    </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Thông tin</h2>
            <dl class="text-sm space-y-1.5">
                <div class="flex justify-between"><dt class="text-base-content/50">Phòng ban</dt><dd>{{ $position->department?->name }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Chức danh</dt><dd>{{ $position->jobTitle?->name ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Quản lý trực tiếp</dt><dd>{{ $position->managerPosition?->title ?? '—' }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Headcount</dt><dd>{{ $position->headcount }}</dd></div>
                <div class="flex justify-between"><dt class="text-base-content/50">Hiệu lực</dt><dd>{{ $position->effective_from?->format('d/m/Y') ?? '—' }} → {{ $position->effective_to?->format('d/m/Y') ?? '—' }}</dd></div>
            </dl>
        </div>

        <div class="bg-base-100 border border-base-200 rounded-xl p-4">
            <h2 class="text-sm font-semibold text-base-content/60 mb-2">Báo cáo trực tiếp ({{ $position->subordinatePositions->count() }})</h2>
            @forelse($position->subordinatePositions as $sub)
                <div class="flex items-center justify-between text-sm py-1">
                    <span>{{ $sub->title }}</span>
                    <span class="badge {{ $sub->status->badgeClass() }} badge-xs">{{ $sub->status->label() }}</span>
                </div>
            @empty
                <p class="text-sm text-base-content/40">Không có.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection

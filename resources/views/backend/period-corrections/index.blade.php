@extends('layouts.backend')
@section('title', 'Đính chính số liệu')

@section('content')
@include('backend.partials.data-process')
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold">Đính chính số liệu</h1>
        <p class="text-sm text-base-content/70 mt-1">Sửa số tổng hợp {{ \App\Support\Wording::scopeInline() }} của kỳ đã chốt. Số gốc luôn được giữ lại; một người lập, người khác duyệt.</p>
    </div>
    @if ($mayCreate)<a href="{{ route('backend.period-corrections.create', ['period' => $period->id]) }}" class="btn btn-primary btn-sm">Lập đính chính</a>@endif
</div>
@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif
@if ($merges)
<div class="alert alert-warning items-start py-3 px-4 mb-4 text-sm"><p><b>Chờ lập đính chính.</b> {{ $merges }} lần gộp hồ sơ làm một người bị đếm hai lần trong {{ $period->name }}. Lập đính chính để giảm các con số liên quan.</p></div>
@endif
<section class="card bg-base-100 border border-base-200" aria-label="Danh sách đính chính">
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th>Lần</th><th>Lý do</th><th>Số ô sửa</th><th>Trạng thái</th><th>Người lập</th><th>Người duyệt</th><th></th></tr></thead>
        <tbody>
            @forelse ($corrections as $item)
            <tr><td>{{ $item->number }}</td><td class="max-w-md">{{ $item->reason }}</td><td>{{ $item->items_count }}</td><td><span class="badge badge-sm {{ $item->status->badgeClass() }}">{{ $item->status->label() }}</span></td>
                <td>{{ $item->creator?->name ?? '–' }}</td><td>{{ $item->approver?->name ?? '–' }}</td><td class="text-right"><a href="{{ route('backend.period-corrections.show', $item) }}" class="btn btn-outline btn-xs">Xem</a></td></tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/70 py-8">{{ $period?->status === \App\Enums\ReportingPeriodStatus::Locked ? 'Kỳ này chưa có đính chính nào.' : 'Kỳ này chưa chốt, số liệu vẫn sửa được ở nơi nhập. Chọn kỳ đã chốt ở phía trên để xem đính chính.' }}</td></tr>
            @endforelse
        </tbody>
    </table></div>
</section>
@endsection

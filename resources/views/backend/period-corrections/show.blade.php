@extends('layouts.backend')
@section('title', 'Đính chính số liệu')

@section('crumb', "Đính chính lần {$correction->number}")

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\CorrectionStatus as Status;
    $n    = fn ($value) => number_format((float) $value, 0, ',', '.');
    $mine = $correction->created_by === $me->id;
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">Đính chính lần {{ $correction->number }}, {{ $correction->period->name }} <span class="badge badge-sm {{ $correction->status->badgeClass() }}">{{ $correction->status->label() }}</span></h1>
        <p class="mt-1">{{ $correction->reason }}</p>
        <p class="text-sm text-base-content/70 mt-1">Người lập: {{ $correction->creator?->name ?? '–' }}@if ($correction->approved_at) · Duyệt: {{ $correction->approver?->name }}, {{ $correction->approved_at->format('H:i d/m/Y') }}@endif @if ($correction->reference) · Văn bản: {{ $correction->reference }}@endif</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($correction->status === Status::Draft && $mine)
        <form method="POST" action="{{ route('backend.period-corrections.destroy', $correction) }}" onsubmit="return confirm('Xóa bản đính chính đang lập?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm">Xóa</button></form>
        <a href="{{ route('backend.period-corrections.edit', $correction) }}" class="btn btn-outline btn-sm">Sửa</a>
        <form method="POST" action="{{ route('backend.period-corrections.submit', $correction) }}">@csrf<button class="btn btn-primary btn-sm">Gửi duyệt</button></form>
        @elseif ($correction->status === Status::Pending && $me->can('reporting_period.approve'))
        <form method="POST" action="{{ route('backend.period-corrections.return', $correction) }}" class="flex gap-2">@csrf<input name="reason" required minlength="5" maxlength="500" aria-label="Lý do trả lại" placeholder="Lý do trả lại" class="input input-bordered input-sm w-48"><button class="btn btn-outline btn-sm">Trả lại</button></form>
        @if ($mine)<p class="text-sm text-base-content/70 self-center">Bạn là người lập nên người khác phải duyệt</p>
        @else<form method="POST" action="{{ route('backend.period-corrections.approve', $correction) }}" onsubmit="return confirm('Duyệt? Báo cáo của kỳ sẽ dùng số sau đính chính.')">@csrf<button class="btn btn-primary btn-sm">Duyệt</button></form>@endif
        @endif
    </div>
</div>
@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif
@if ($correction->status === Status::Draft && $correction->returned_reason)<div class="alert alert-warning py-2 px-4 mb-4 text-sm">Bị trả lại: {{ $correction->returned_reason }}</div>@endif
<section class="card bg-base-100 border border-base-200" aria-label="Các con số">
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th>Con số</th><th class="text-right">Số gốc</th><th class="text-right">Số sau đính chính</th><th class="text-right">Chênh lệch</th><th>Căn cứ</th></tr></thead>
        <tbody>
            @foreach ($correction->items as $item)
            @php($delta = (float) $item->corrected_value - (float) $item->original_value)
            <tr><td>{{ $names[$item->cell()] ?? $item->cell() }}</td><td class="text-right">{{ $n($item->original_value) }}</td><td class="text-right font-medium">{{ $n($item->corrected_value) }}</td><td class="text-right">{{ ($delta > 0 ? '+' : '') . $n($delta) }}</td><td>{{ $item->evidence_ref }}</td></tr>
            @endforeach
        </tbody>
    </table></div>
</section>
<p class="text-sm text-base-content/70 mt-3">Nếu sai do thông tin của một người, hãy sửa cả hồ sơ người đó ở kỳ đang mở kế tiếp, để lần chép từ kỳ trước không lặp lại chỗ sai.</p>
@endsection

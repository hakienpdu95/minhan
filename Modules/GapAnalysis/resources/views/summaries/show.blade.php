@extends('layouts.backend')
@section('title', 'Tổng hợp khoảng cách')
@section('crumb', "{$summary->jobPosition->name} v{$summary->version_no}")

@section('content')
@php
    $labels = \Modules\GapAnalysis\Models\GapSummaryItem::LABELS;
    $cell   = fn (?int $n) => $n === null ? new \Illuminate\Support\HtmlString('<span class="text-base-content/70" title="Ẩn vì ít người">Ẩn</span>') : number_format($n, 0, ',', '.');
    $levels = collect($table['rows'])->flatMap(fn ($row) => array_keys($row['levels']))->unique()->sort();
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $summary->jobPosition->name }}, bản v{{ $summary->version_no }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $summary->organization->name }}. Khung {{ $summary->framework->code }} {{ $summary->framework->version }}. {{ $summary->isFinalized() ? "Chốt {$summary->finalized_at->format('H:i d/m/Y')} bởi {$summary->finalizer->name}" : "Bản nháp do {$summary->creator->name} lập" }}.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($real && $summary->isFinalized())<a href="{{ route('backend.gap-summaries.show', $published ? $summary : [$summary, 'published' => 1]) }}" class="btn btn-ghost btn-sm">{{ $published ? 'Xem số thật' : 'Xem bản đã ẩn' }}</a>@endif
        @if ($canOrder)<a href="{{ route('backend.training-orders.upskilling.create', ['summary' => $summary->id]) }}" class="btn btn-primary btn-sm">Đặt đào tạo nâng cao</a>@endif
        @if ($real && ! $summary->isFinalized())
        <form method="POST" action="{{ route('backend.gap-summaries.destroy', $summary) }}" onsubmit="return confirm('Xóa bản nháp này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa nháp</button></form>
        <form method="POST" action="{{ route('backend.gap-summaries.finalize', $summary) }}" onsubmit="return confirm('Hệ thống đếm lại rồi khóa bản này. Chốt?')">@csrf<button class="btn btn-primary btn-sm">Chốt</button></form>
        @endif
    </div>
</div>

@foreach ($errors->all() as $error)<div class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach
@if ($stale)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm flex flex-wrap items-center justify-between gap-2">
    <span>{{ $stale }} Không đặt đơn mới theo bản này được; đơn đã lập vẫn tiếp tục.</span>
    @if ($draft)<a href="{{ route('backend.gap-summaries.show', $draft) }}" class="btn btn-primary btn-sm">Mở bản nháp mới</a>
    @else<form method="POST" action="{{ route('backend.gap-summaries.store') }}">@csrf<input type="hidden" name="job_position_id" value="{{ $summary->job_position_id }}"><button class="btn btn-primary btn-sm">Lập bản tổng hợp mới</button></form>@endif
</div>
@endif
@if ($summary->isFinalized() && ! $current)<div class="alert py-3 px-4 mb-4 text-sm">Đã có bản chốt mới hơn. Bản này chỉ để xem lại.</div>@endif

<p class="text-sm mb-3">Số người: <span class="font-semibold">{{ $cell($table['people']) }}</span>. Chỉ gồm người đã đồng ý cho dùng Bản sao số, và chỉ năng lực bắt buộc của vị trí.
    @if ($table['masked']) Nhóm từ 1 đến {{ $min - 1 }} người bị ẩn, kèm một số ô khác để không trừ ngược ra được.@endif</p>

<div class="card bg-base-100 border border-base-200 overflow-x-auto mb-5">
    <h2 class="font-semibold px-4 pt-4">Theo tình trạng</h2>
    <table class="table table-sm">
        <thead><tr><th>Năng lực</th>@foreach ($labels as $label)<th class="text-right whitespace-normal align-bottom">{{ $label }}</th>@endforeach @if ($quotas)<th class="text-right whitespace-normal align-bottom">Còn đặt được</th>@endif</tr></thead>
        <tbody>@foreach ($table['rows'] as $row)
            <tr><td class="min-w-48">{{ $row['competency'] }}<p class="text-xs text-base-content/70">Tối thiểu L{{ $row['min_level'] }}, mục tiêu L{{ $row['target_level'] }}</p></td>
                @foreach ($labels as $column => $label)<td class="text-right tabular-nums">{{ $cell($row['columns'][$column]) }}</td>@endforeach
                @if ($quotas)<td class="text-right tabular-nums font-semibold">{{ $quotas[$row['competency_id']]['left'] }}</td>@endif</tr>
        @endforeach</tbody>
    </table>
</div>

<div class="card bg-base-100 border border-base-200 overflow-x-auto">
    <h2 class="font-semibold px-4 pt-4">Theo cấp hiện tại</h2>
    <p class="text-xs text-base-content/70 px-4">Không gồm người chưa đủ dữ liệu hoặc cần xác minh lại.</p>
    <table class="table table-sm">
        <thead><tr><th>Năng lực</th>@foreach ($levels as $level)<th class="text-right">{{ $level === 0 ? 'Chưa đạt L1' : "L{$level}" }}</th>@endforeach</tr></thead>
        <tbody>@foreach ($table['rows'] as $row)
            <tr><td class="min-w-48">{{ $row['competency'] }}</td>@foreach ($levels as $level)<td class="text-right tabular-nums">{{ $cell(array_key_exists($level, $row['levels']) ? $row['levels'][$level] : 0) }}</td>@endforeach</tr>
        @endforeach</tbody>
    </table>
</div>
@endsection

@extends('layouts.backend')
@section('title', 'Đặt đào tạo nâng cao')

@section('content')
@php
    $number = fn ($n) => number_format((int) $n, 0, ',', '.');
    $level  = fn (int $n) => $n === 0 ? 'Chưa đạt L1' : "L{$n}";
    $here   = route('backend.training-orders.upskilling.create');
@endphp
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Đặt đào tạo nâng cao: {{ $summary->jobPosition->name }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Theo <a href="{{ route('backend.gap-summaries.show', $summary) }}" class="link">bản tổng hợp khoảng cách v{{ $summary->version_no }}</a>, chốt {{ $summary->finalized_at->format('H:i d/m/Y') }}, khung {{ $summary->framework->code }} {{ $summary->framework->version }}.</p>
</div>

@foreach (array_unique([...$errors->all(), ...array_filter([$problem])]) as $error)<div class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach
@if ($stale)<div class="alert alert-warning py-3 px-4 mb-4 text-sm">Đã có kết quả đánh giá lại sau khi chốt bản tổng hợp này. Nên lập và chốt bản mới trước khi đặt thêm.</div>@endif

<form method="GET" action="{{ $here }}" class="card bg-base-100 border border-base-200 mb-5 overflow-x-auto">
    <input type="hidden" name="summary" value="{{ $summary->id }}">
    <h2 class="font-semibold px-4 pt-4">1. Chọn năng lực cần học</h2>
    <table class="table table-sm">
        <thead><tr><th></th><th>Năng lực</th><th>Đang ở cấp</th><th class="text-right">Cần đào tạo</th><th class="text-right">Còn đặt được</th><th>Từ cấp</th><th>Tới cấp</th><th>Số người</th></tr></thead>
        <tbody>
            @foreach ($summary->items as $item)
            @php([$quota, $line, $key] = [$quotas[$item->competency_id], $lines[$item->competency_id] ?? null, $item->competency_id])
            <tr>
                <td><input type="checkbox" name="lines[{{ $key }}][on]" value="1" class="checkbox checkbox-sm" aria-label="Chọn {{ $item->competency_label }}" @checked($line) @disabled($quota['left'] === 0)></td>
                <td class="min-w-48">{{ $item->competency_label }}<p class="text-xs text-base-content/70">Tối thiểu L{{ $item->min_level }}, mục tiêu L{{ $item->target_level }}</p></td>
                <td class="text-xs">{{ collect($item->levelCounts())->filter()->map(fn ($people, $n) => $level($n) . ": {$people}")->join(', ') ?: 'Chưa có' }}</td>
                <td class="text-right tabular-nums">{{ $number($quota['needs']) }}</td>
                <td class="text-right tabular-nums">{{ $number($quota['left']) }}@if ($quota['open'] || $quota['trained'])<p class="text-xs text-base-content/70 whitespace-nowrap">Đã trừ {{ $quota['open'] }} đang mở, {{ $quota['trained'] }} chờ đánh giá lại</p>@endif</td>
                <td><select name="lines[{{ $key }}][from_level]" class="select select-bordered select-xs min-w-28" aria-label="Từ cấp">@foreach (range(0, $item->target_level - 1) as $n)<option value="{{ $n }}" @selected(($line['from_level'] ?? 0) === $n)>{{ $level($n) }}</option>@endforeach</select></td>
                <td><select name="lines[{{ $key }}][to_level]" class="select select-bordered select-xs min-w-16" aria-label="Tới cấp">@foreach (range(1, $item->target_level) as $n)<option value="{{ $n }}" @selected(($line['to_level'] ?? $item->target_level) === $n)>L{{ $n }}</option>@endforeach</select></td>
                <td><input type="number" name="lines[{{ $key }}][quantity]" min="0" max="{{ $quota['left'] }}" value="{{ $line['quantity'] ?? $quota['left'] }}" class="input input-bordered input-xs w-20" aria-label="Số người"></td>
            </tr>
            @endforeach
        </tbody>
    </table>
    <div class="p-4 text-right"><button class="btn btn-primary btn-sm">Tìm khóa học</button></div>
</form>

@if ($courses !== null)
<form method="POST" action="{{ route('backend.training-orders.upskilling.store') }}" class="card bg-base-100 border border-base-200 p-4">
    @csrf
    <input type="hidden" name="summary" value="{{ $summary->id }}">
    @foreach ($lines as $id => $line)
    <input type="hidden" name="lines[{{ $id }}][on]" value="1">
    @foreach (['from_level', 'to_level', 'quantity'] as $field)<input type="hidden" name="lines[{{ $id }}][{{ $field }}]" value="{{ $line[$field] }}">@endforeach
    @endforeach
    <h2 class="font-semibold mb-2">2. Chọn khóa học</h2>
    <ul class="divide-y divide-base-200 mb-4">
        @forelse ($courses as ['offering' => $offering, 'blockers' => $blockers])
        <li class="py-2 text-sm">
            <label class="flex items-start gap-3 {{ $blockers ? '' : 'cursor-pointer' }}">
                <input type="radio" name="offering_id" value="{{ $offering->id }}" class="radio radio-sm mt-0.5" required @disabled($blockers) @checked(old('offering_id') === $offering->id)>
                <span><span class="font-medium">{{ $offering->academicMajor->optionLabel() }}</span>, {{ $offering->organization->name }}
                    @if ($blockers)<span class="block text-xs text-base-content/70">Không khớp: {{ implode(' ', $blockers) }}</span>
                    @else<span class="block text-xs text-success">Khớp mọi năng lực đã chọn</span>@endif</span>
            </label>
        </li>
        @empty
        <li class="py-2 text-sm">Chưa có khóa học nào được xác nhận.</li>
        @endforelse
    </ul>
    @if ($courses->contains(fn ($row) => $row['blockers'] === []))
    @php([$low, $high] = [max(array_column($lines, 'quantity')), min(array_sum(array_column($lines, 'quantity')), $summary->people_count)])
    <h2 class="font-semibold mb-2">3. Gửi đơn</h2>
    <div class="grid gap-3 items-end sm:grid-cols-4">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Số người (từ {{ $low }} đến {{ $high }})</span>
            <input type="number" name="quantity" value="{{ old('quantity', $low) }}" min="{{ $low }}" max="{{ $high }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Cần xong trước ngày</span>
            <input type="date" name="needed_by" value="{{ old('needed_by') }}" min="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col sm:col-span-2"><span class="label-text text-xs font-medium mb-1">Yêu cầu thêm (cơ sở đào tạo đọc được, không ghi tên người học)</span>
            <input type="text" name="note" value="{{ old('note') }}" maxlength="500" class="input input-bordered input-sm w-full"></label>
    </div>
    <p class="text-xs text-base-content/70 mt-2">Một người có thể học nhiều năng lực, nên số người không nhỏ hơn năng lực đông nhất. Cơ sở đào tạo chỉ thấy số lượng, không thấy tên.</p>
    <div class="text-right mt-3"><button class="btn btn-primary btn-sm">Gửi đơn</button></div>
    @endif
</form>
@endif
@endsection

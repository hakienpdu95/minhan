@extends('layouts.backend')
@section('title', 'Chỉ số')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Chỉ số</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Các chỉ số theo dõi nhân lực và năng lực của một kỳ @if ($period)· {{ $period->name }} <span class="badge badge-sm whitespace-nowrap {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span>@endif</p>
    </div>
    @if ($period)
    <form method="GET"><label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
        <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
            @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
        </select></label><noscript><button class="btn btn-sm">Xem</button></noscript></form>
    @endif
</div>

@if ($errors->any())<div class="alert alert-error text-sm mb-5">{{ $errors->first() }}</div>@endif

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70">Chưa có kỳ báo cáo nào.</div>
@else
@php($when = $period->locked_at ? 'Số đã lưu lúc chốt kỳ ' . $period->locked_at->format('d/m/Y H:i') . '.' : 'Số tạm tính tại thời điểm xem.')
@if ($system)
@include('backend.indicators._table', ['title' => config('reporting.scope_label'), 'items' => $system, 'tally' => $systemTally,
    'note' => $when . (\App\Support\OpenPeriodEstimate::applies($period) ? ' ' . \App\Support\OpenPeriodEstimate::label() . ': áp dụng cho số người có dấu ≈, tỷ lệ tính từ số đã làm tròn.' : '') . ' Nhóm dưới ' . config('reporting.min_cell_size') . ' người bị ẩn, kể cả khi suy ra được bằng phép trừ.'])
@endif
@if ($organization)
@include('backend.indicators._table', ['title' => 'Toàn đơn vị', 'items' => $organization, 'tally' => $ownTally,
    'note' => $when . ' Số thật của đơn vị bạn, chỉ người quản lý phát triển nhân sự của đơn vị thấy.'])
@endif

@if ($approvals)
<section class="card bg-base-100 border border-base-200 p-4 overflow-x-auto">
    <h2 class="font-semibold">Phê duyệt công thức</h2>
    <p class="text-xs text-base-content/70 mb-2">Ghi văn bản phê duyệt đúng công thức đang hiện ở bảng trên. Chỉ áp dụng cho kỳ chốt từ sau lúc ghi; báo cáo tải về chỉ lấy chỉ số đã phê duyệt.</p>
    <table class="table table-sm">
        <thead><tr><th>Chỉ số</th><th>Trạng thái</th><th>Văn bản phê duyệt</th></tr></thead>
        <tbody>
            @foreach ($approvals as $indicator)
            <tr>
                <td>{{ $indicator->name }} <span class="text-xs text-base-content/70">{{ $indicator->code }}</span></td>
                <td class="text-xs">@if ($indicator->isApproved())Đã phê duyệt, {{ $indicator->formulaApprover?->name }} ghi ngày {{ $indicator->formula_approved_at->format('d/m/Y') }}@else Chưa phê duyệt @endif</td>
                <td>@if ($indicator->isApproved()){{ $indicator->formula_approved_basis }}
                    @else<form method="POST" action="{{ route('backend.indicators.approve', $indicator) }}" class="flex gap-2" onsubmit="return confirm('Ghi nhận công thức này đã được phê duyệt?')">@csrf
                        <input name="approval_ref" required maxlength="255" placeholder="Số, ngày văn bản" aria-label="Văn bản phê duyệt {{ $indicator->code }}" class="input input-bordered input-sm w-full">
                        <button class="btn btn-sm btn-outline whitespace-nowrap">Ghi nhận</button></form>@endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</section>
@endif
@endif
@endsection

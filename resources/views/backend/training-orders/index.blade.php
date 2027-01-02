@extends('layouts.backend')
@section('title', 'Đặt hàng đào tạo')

@section('content')
@php
    $number = fn ($n) => number_format((int) $n, 0, ',', '.');
    $left   = fn ($demand) => $shortages[substr($demand->jobCategory->code, 0, 4)] ?? null;
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Đặt hàng đào tạo</h1>
        <p class="text-sm text-base-content/60 mt-0.5">Đặt cơ sở đào tạo dạy nghề đang thiếu người, hoặc đào tạo nâng cao cho người đang làm.</p>
    </div>
    @if ($period)
    <form method="GET" class="flex flex-wrap items-end gap-2">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái đơn</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()"><option value="">Tất cả</option>
                @foreach (\App\Enums\ExchangeStatus::cases() as $case)<option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></label>
    </form>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if ($approvalMode)
<form method="POST" action="{{ route('backend.training-orders.approval-mode') }}" class="card bg-base-100 border border-base-200 p-4 mb-5 flex-row flex-wrap items-end gap-2">
    @csrf @method('PUT')
    <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Đơn của đơn vị bạn được gửi thế nào</span>
        <select name="mode" class="select select-bordered select-sm">@foreach (\App\Support\OrderApproval::LABELS as $value => $label)<option value="{{ $value }}" @selected($approvalMode === $value)>{{ $label }}</option>@endforeach</select></label>
    <button class="btn btn-outline btn-sm">Lưu</button>
    <p class="text-xs text-base-content/70 basis-full">Áp dụng cho đơn lập từ lúc lưu. Người duyệt phải khác người lập đơn.</p>
</form>
@endif

@if ($overview)
@include('backend.training-orders._overview')
@endif
@if ($upskilling->isNotEmpty() || $canUpskill)
@include('backend.training-orders._upskilling')
@endif

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/60">Chưa có kỳ báo cáo nào.</div>
@else
@if ($chosen)
@php($own = $writer->unordered($chosen))
<div class="card bg-base-100 shadow-sm border border-primary mb-5">
    <div class="card-body p-4">
        <h2 class="font-semibold">Đặt hàng: {{ $chosen->jobCategory->code }} – {{ $chosen->jobCategory->name }}, {{ $chosen->ward->fullName() }}</h2>
        @if ($offerings->isEmpty())
        <p class="text-sm">Chưa có cơ sở đào tạo nào dạy nghề này với số liệu đã được {{ \App\Support\Wording::reviewer() }} xác nhận trong kỳ {{ $period->code }}.</p>
        <div><a href="{{ route('backend.training-orders.index', ['period' => $period->id]) }}" class="btn btn-ghost btn-sm">Quay lại</a></div>
        @else
        <form method="POST" action="{{ route('backend.training-orders.store') }}" class="grid gap-3 items-end md:grid-cols-6">
            @csrf
            <input type="hidden" name="demand_id" value="{{ $chosen->id }}">
            <label class="flex flex-col min-w-0 md:col-span-4"><span class="label-text text-xs font-medium mb-1">Cơ sở đào tạo và ngành</span>
                <select name="offering_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn cơ sở</option>
                    @foreach ($offerings as $offering)<option value="{{ $offering->id }}" @selected(old('offering_id') === $offering->id)>{{ $offering->organization->name }} – {{ $offering->academicMajor->optionLabel() }}@if ($offering->enrollment_quota !== null), chỉ tiêu {{ $number($offering->enrollment_quota) }}@endif</option>@endforeach
                </select></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Số người</span>
                <input type="number" name="quantity" value="{{ old('quantity', min($own, $left($chosen) ?? $own)) }}" min="1" max="{{ min($own, $left($chosen) ?? $own) }}" required class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Cần trước ngày</span>
                <input name="needed_by" value="{{ old('needed_by') }}" data-min-date="{{ today()->format('Y-m-d') }}" class="input input-bordered input-sm w-full fp-init"></label>
            <label class="flex flex-col md:col-span-4"><span class="label-text text-xs font-medium mb-1">Yêu cầu thêm</span>
                <input type="text" name="note" value="{{ old('note') }}" maxlength="500" placeholder="VD: thực hành tại nhà máy 2 tháng cuối" class="input input-bordered input-sm w-full"></label>
            <div class="flex gap-2 justify-end md:col-span-2">
                <a href="{{ route('backend.training-orders.index', ['period' => $period->id]) }}" class="btn btn-ghost btn-sm">Bỏ qua</a>
                <button class="btn btn-primary btn-sm">Gửi đơn</button>
            </div>
        </form>
        @endif
    </div>
</div>
@endif

@if ($progress)
@include('backend.training-orders._progress')
@endif

@if ($canPlace)
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">Nhu cầu có thể đặt hàng</h2>
        <p class="text-xs text-base-content/60">Chỉ gồm nhu cầu đã được xác nhận. "{{ \App\Support\Wording::scope() }} còn thiếu" là số cần tuyển trừ số người đang tìm việc và các đơn đã đặt cho nghề đó.@if (\App\Support\OpenPeriodEstimate::applies($period)) <b>{{ \App\Support\OpenPeriodEstimate::label() }}.</b>@endif</p>
    </div>
    <table class="table table-sm">
        <thead><tr>@if ($demands->pluck('organization_id')->unique()->count() > 1)<th>Tổ chức</th>@endif<th>Nghề</th><th>Xã, phường</th><th class="text-right">Cần tuyển</th><th class="text-right">Chưa đặt</th><th class="text-right">{{ \App\Support\Wording::scope() }} còn thiếu</th><th></th></tr></thead>
        <tbody>
            @forelse ($demands as $demand)
            @php([$own, $short] = [$writer->unordered($demand), $left($demand)])
            <tr>
                @if ($demands->pluck('organization_id')->unique()->count() > 1)<td>{{ $demand->organization->name }}</td>@endif
                <td class="min-w-48">{{ $demand->jobCategory->code }} – {{ $demand->jobCategory->name }}</td>
                <td>{{ $demand->ward->fullName() }}</td>
                <td class="text-right tabular-nums">{{ $number($demand->quantity) }}</td>
                <td class="text-right tabular-nums">{{ $number($own) }}</td>
                <td class="text-right tabular-nums">@if ($short === null)<span class="text-base-content/60" title="Số người tìm việc quá ít nên không công bố">Không công bố</span>@else{{ $number($short) }}@endif</td>
                <td class="text-right">@if ($own > 0 && $short !== 0)<a href="{{ route('backend.training-orders.index', ['period' => $period->id, 'demand' => $demand->id]) }}" class="btn btn-outline btn-xs whitespace-nowrap">Đặt hàng</a>@else<span class="text-xs text-base-content/60 whitespace-nowrap">{{ $own === 0 ? 'Đã đặt đủ' : 'Không thiếu' }}</span>@endif</td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/60 py-8">Chưa có nhu cầu tuyển dụng nào được xác nhận trong kỳ này.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <h2 class="font-semibold px-4 pt-4">Đơn đào tạo cho nhu cầu tuyển dụng</h2>
    <table class="table table-sm">
        <thead><tr><th>Doanh nghiệp</th><th>Cơ sở đào tạo</th><th>Nghề, ngành</th><th class="text-right">Số người</th><th>Yêu cầu</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse ($orders as ['order' => $order, 'may' => $may])
            <tr>
                <td>{{ $order->organization->name }}</td>
                <td>{{ $order->provider->name }}</td>
                <td class="min-w-48">{{ $order->jobCategory->code }} – {{ $order->jobCategory->name }}<p class="text-xs text-base-content/70">{{ $order->academicMajor->optionLabel() }}</p></td>
                <td class="text-right tabular-nums">{{ $number($order->quantity) }}@if ($order->trained_quantity !== null)<p class="text-xs text-base-content/70 whitespace-nowrap">Đã đào tạo {{ $number($order->trained_quantity) }}</p>@endif</td>
                <td class="text-xs">@if ($order->needed_by)<p class="whitespace-nowrap">Cần trước {{ $order->needed_by->format('d/m/Y') }}</p>@endif{{ $order->note }}</td>
                <td>@include('backend.partials.exchange-status', ['request' => $order])</td>
                <td class="text-right">
                    @include('backend.partials.exchange-actions', ['request' => $order, 'may' => $may, 'route' => 'backend.training-orders'])
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/60 py-8">Chưa có đơn nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $orders->links() }}</div>
@endif
@endsection

<x-form-widgets />

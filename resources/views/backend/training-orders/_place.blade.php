{{-- Lập đơn cho một nhu cầu: chỉ hiện đúng việc này, không lẫn các danh sách khác. Tham số: chosen, period, offerings, shortages, writer, approval, orders, number. --}}
@php
    $own   = $writer->unordered($chosen);
    $short = $shortages[substr($chosen->jobCategory->code, 0, 4)] ?? null;
    $most  = min($own, $short ?? $own);
    $list  = route('backend.training-orders.index', ['period' => $period->id]);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold">Đặt đào tạo: {{ $chosen->jobCategory->name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Mã nghề {{ $chosen->jobCategory->code }} · {{ $chosen->ward->name }} · Kỳ {{ $period->code }}</p>
    </div>
    <a href="{{ $list }}" class="btn btn-ghost btn-sm">Chọn nhu cầu khác</a>
</div>
@include('backend.training-orders._errors')

<section class="card bg-base-100 border border-base-200 p-5 mb-5">
    <dl class="flex flex-wrap gap-x-10 gap-y-3">
        @foreach (['Cần tuyển' => $chosen->quantity, 'Đã đặt' => $chosen->quantity - $own, \App\Support\Wording::scope() . ' còn thiếu' . (\App\Support\OpenPeriodEstimate::applies($period) ? ' (ước tính)' : '') => $short, 'Đặt thêm được' => $offerings->isEmpty() ? 0 : $most] as $label => $value)
        <div><dt class="text-xs text-base-content/70">{{ $label }}</dt><dd class="text-xl font-semibold tabular-nums">{{ $value === null ? 'Không công bố' : $number($value) }}</dd></div>
        @endforeach
    </dl>
    <div class="border-t border-base-200 mt-4 pt-4">
        @if ($most === 0)
        <p class="text-sm">{{ $own === 0 ? 'Nhu cầu này đã đặt đủ người.' : 'Nghề này không còn thiếu người nên không đặt thêm.' }}</p>
        @elseif ($offerings->isEmpty())
        <p class="font-medium">Chưa đặt được: chưa có cơ sở nào dạy nghề này.</p>
        <p class="text-sm text-base-content/70 mt-1">Chỉ tính ngành đào tạo đã được {{ \App\Support\Wording::reviewer() }} xác nhận trong kỳ {{ $period->code }}.</p>
        @else
        <form method="POST" action="{{ route('backend.training-orders.store') }}" class="grid gap-4 md:grid-cols-4">
            @csrf
            <input type="hidden" name="demand_id" value="{{ $chosen->id }}">
            <div class="flex flex-col min-w-0 md:col-span-2"><label for="offering_id" class="label-text text-xs font-medium mb-1">Cơ sở đào tạo và ngành *</label>
                <select id="offering_id" name="offering_id" required class="select select-bordered select-sm w-full ts-init">@if ($offerings->count() > 1)<option value="">Chọn cơ sở</option>@endif
                    @foreach ($offerings as $offering)<option value="{{ $offering->id }}" @selected(old('offering_id') === $offering->id)>{{ $offering->organization->name }} – {{ $offering->academicMajor->optionLabel() }}@if ($offering->enrollment_quota !== null), chỉ tiêu {{ $number($offering->enrollment_quota) }}@endif</option>@endforeach
                </select></div>
            <label class="flex flex-col min-w-0"><span class="label-text text-xs font-medium mb-1">Số người * (tối đa {{ $number($most) }})</span>
                <input type="number" name="quantity" value="{{ old('quantity', $most) }}" min="1" max="{{ $most }}" required class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col min-w-0"><span class="label-text text-xs font-medium mb-1">Cần xong trước ngày</span>
                <input name="needed_by" value="{{ old('needed_by') }}" data-min-date="{{ today()->format('Y-m-d') }}" class="input input-bordered input-sm w-full fp-init"></label>
            <label class="flex flex-col min-w-0 md:col-span-4"><span class="label-text text-xs font-medium mb-1">Yêu cầu thêm</span>
                <input name="note" value="{{ old('note') }}" maxlength="500" placeholder="VD: thực hành tại nhà máy 2 tháng cuối" class="input input-bordered input-sm w-full"></label>
            <div class="flex flex-wrap items-center justify-end gap-3 md:col-span-4">
                <a href="{{ $list }}" class="btn btn-ghost btn-sm">Hủy</a>
                <button class="btn btn-primary btn-sm">{{ $approval === \App\Support\OrderApproval::DIRECT ? 'Gửi cho cơ sở đào tạo' : 'Gửi duyệt nội bộ' }}</button>
            </div>
        </form>
        @endif
    </div>
</section>
@includeWhen($orders->isNotEmpty(), 'backend.training-orders._orders')

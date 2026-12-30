@extends('layouts.backend')
@section('title', 'Nhu cầu tuyển dụng: ' . $demand->jobCategory->name)

@section('crumb', $demand->jobCategory->name)

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\RecruitmentDemandStatus as Status;
    $number  = fn ($n) => number_format((int) $n, 0, ',', '.');
    $missing = $demand->missing();
    $none    = new \Illuminate\Support\HtmlString('<span class="text-base-content/70">Chưa ghi</span>');
    $dl      = 'grid grid-cols-[8.5rem_minmax(0,1fr)] sm:grid-cols-[11rem_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-sm';
    $labels  = ['quantity' => 'số người', 'salary_min' => 'lương thấp nhất', 'salary_max' => 'lương cao nhất', 'min_qualification_level' => 'trình độ', 'required_skills' => 'kỹ năng khác', 'needed_by' => 'thời điểm cần người'];
    $describe = function ($log, string $action) use ($number, $labels) {
        $context = $log->context_map;
        $fields  = $action === 'updated' ? array_diff_key(array_intersect_key($labels, array_flip(explode(',', (string) ($context['fields'] ?? '')))), ['quantity' => 0]) : [];

        return array_filter([
            $action === 'created' ? $number($context['quantity'] ?? 0) . ' người' : null,
            $action === 'updated' && isset($context['old_quantity'], $context['quantity']) && (int) $context['old_quantity'] !== (int) $context['quantity'] ? "số người từ {$number($context['old_quantity'])} thành {$number($context['quantity'])}" : null,
            implode(', ', $fields),
        ]);
    };
    $change  = $previous ? $demand->quantity - $previous->quantity : null;
@endphp
<div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3 mb-4">
    <div class="flex-1 basis-80 max-w-3xl">
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $demand->jobCategory->name }} <span class="badge badge-sm {{ $demand->status->badgeClass() }}">{{ $demand->status->label() }}</span></h1>
        <p class="mt-1">{{ $demand->organization->name }} cần tuyển <b>{{ $number($demand->quantity) }} người</b> làm việc tại {{ $demand->ward->fullName() }}{{ $demand->needed_by ? ', trước ngày ' . $demand->needed_by->format('d/m/Y') : '' }}.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('backend.recruitment-demands.index', ['period' => $demand->period_id]) }}" class="btn btn-ghost btn-sm">Về danh sách</a>
        @if ($may['cancel'])<form method="POST" action="{{ route('backend.recruitment-demands.cancel', $demand) }}" onsubmit="return confirm('Hủy nhu cầu này? Số người sẽ không được tính nữa.')">@csrf<button class="btn btn-ghost btn-sm text-error">Hủy nhu cầu</button></form>@endif
        @if ($may['reopen'])<form method="POST" action="{{ route('backend.recruitment-demands.reopen', $demand) }}">@csrf<button class="btn btn-outline btn-sm">Đưa về dự kiến</button></form>@endif
        @if ($may['edit'])<a href="{{ route('backend.recruitment-demands.edit', $demand) }}" class="btn btn-outline btn-sm">Sửa</a>@endif
        @if ($next)<a href="{{ route('backend.recruitment-demands.show', $next) }}" class="btn btn-outline btn-sm">Xem dòng chờ tiếp theo</a>@endif
        @if ($may['order'])<a href="{{ route('backend.training-orders.index', ['period' => $demand->period_id, 'demand' => $demand->id]) }}" class="btn btn-primary btn-sm">Đặt hàng đào tạo</a>@endif
        @if ($may['confirm'])<form method="POST" action="{{ route('backend.recruitment-demands.confirm') }}">@csrf<input type="hidden" name="ids[]" value="{{ $demand->id }}"><button class="btn btn-success btn-sm">Xác nhận</button></form>@endif
    </div>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@if ($demand->status === Status::Planned && ($missing || $ownEntry))
<div class="card bg-base-100 border border-base-200 px-5 py-3 mb-4 text-sm grid gap-1">
    @if ($missing)<p><b>Chưa ghi:</b> {{ implode(', ', $missing) }}. Vẫn xác nhận được, nhưng ghi đủ thì dễ tìm người và đặt hàng đào tạo hơn.</p>@endif
    @if ($ownEntry)<p>Bạn nhập số liệu này nên cần người khác xác nhận.</p>@endif
</div>
@endif

<div class="grid gap-4 grid-cols-[minmax(0,1fr)] lg:grid-cols-2 items-start">
    <div class="grid gap-4">
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Nhu cầu</h2>
            <dl class="{{ $dl }}">
                <dt class="text-base-content/70">Tổ chức</dt><dd class="font-medium">{{ $demand->organization->name }}</dd>
                <dt class="text-base-content/70">Nghề</dt><dd><span class="font-medium">{{ $demand->jobCategory->code }} – {{ $demand->jobCategory->name }}</span>
                    @if ($demand->jobCategory->parent)<p class="text-xs text-base-content/70 mt-0.5">Thuộc nhóm {{ $demand->jobCategory->parent->code }} – {{ $demand->jobCategory->parent->name }}</p>@endif</dd>
                <dt class="text-base-content/70">Nơi làm việc</dt><dd class="font-medium">{{ $demand->ward->fullName() }}</dd>
                <dt class="text-base-content/70">Số người cần tuyển</dt><dd><span class="font-medium">{{ $number($demand->quantity) }}</span>
                    @if ($previous)<p class="text-xs text-primary mt-0.5"><a href="{{ route('backend.recruitment-demands.show', $previous) }}" class="link">{{ $previous->period->name }}</a>: {{ $number($previous->quantity) }}{{ $change ? ($change > 0 ? ', tăng ' : ', giảm ') . $number(abs($change)) : ', không đổi' }}</p>@endif</dd>
                <dt class="text-base-content/70">Cần người trước</dt><dd class="font-medium">{{ $demand->needed_by?->format('d/m/Y') ?? $none }}</dd>
                <dt class="text-base-content/70">Mức lương</dt><dd class="font-medium">{{ $demand->payRange() ? Str::ucfirst($demand->payRange()) : $none }}</dd>
            </dl>
        </section>

        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Yêu cầu với người được tuyển</h2>
            <dl class="{{ $dl }}">
                <dt class="text-base-content/70">Trình độ tối thiểu</dt><dd class="font-medium">{{ $demand->min_qualification_level?->label() ?? $none }}</dd>
                <dt class="text-base-content/70">Kỹ năng khác</dt><dd class="font-medium wrap-anywhere">{{ $demand->required_skills ?? $none }}</dd>
            </dl>
            <h3 class="text-sm font-medium mt-4 mb-1">Năng lực theo khung{{ $demand->competencies->isNotEmpty() ? ' (' . $demand->competencies->count() . ')' : '' }}</h3>
            @if ($demand->competencies->isEmpty())<p class="text-sm text-base-content/70">Chưa chọn năng lực nào.</p>
            @else
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($demand->competencies->sortBy('code') as $competency)<li class="flex items-baseline justify-between gap-3 py-2"><span>{{ $competency->name }} <span class="text-xs text-base-content/70">{{ $competency->code }}</span></span><span class="shrink-0 {{ $competency->pivot->min_level ? 'font-medium' : 'text-base-content/70' }}">{{ $competency->pivot->min_level ? "Từ mức {$competency->pivot->min_level}" : 'Không ghi mức' }}</span></li>@endforeach
            </ul>
            @endif
        </section>
    </div>

    <div class="grid gap-4">
        @include('backend.partials.record-source', ['record' => $demand])

        @if ($orders !== null)
        <section class="card bg-base-100 border border-base-200 p-5">
            <h2 class="font-semibold mb-3">Đặt hàng đào tạo</h2>
            @if ($orders->isEmpty())<p class="text-sm text-base-content/70">{{ $demand->status === Status::Confirmed ? 'Chưa đặt cơ sở nào đào tạo cho nhu cầu này.' : 'Nhu cầu được xác nhận rồi mới đặt hàng đào tạo được.' }}</p>
            @else
            <ul class="text-sm divide-y divide-base-200">
                @foreach ($orders as $order)<li class="flex items-center justify-between gap-3 py-2"><span>{{ $order->provider->name }}, {{ $number($order->quantity) }} người{{ $order->trained_quantity !== null ? ', đã đào tạo ' . $number($order->trained_quantity) : '' }}</span><span class="badge badge-sm whitespace-nowrap {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span></li>@endforeach
            </ul>
            @endif
        </section>
        @endif

        @include('backend.partials.record-history', ['record' => $demand, 'did' => 'Thêm nhu cầu', 'describe' => $describe])
    </div>
</div>
@endsection

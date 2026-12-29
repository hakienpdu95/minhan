{{-- Nối từ báo cáo khoảng cách sang kế hoạch học tập. Tham số: analysis, plans, canPlan. --}}
@php
    $open = $plans->first(fn ($plan) => $plan->status->isOpen());
@endphp
@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif
@if ($plans->isNotEmpty() || $canPlan)
<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body p-4 gap-3">
        <h2 class="font-semibold">Kế hoạch học tập</h2>
        @foreach ($plans as $plan)
        <p class="text-sm">
            <a href="{{ route('backend.development-plans.show', $plan) }}" class="link">{{ $plan->name }}</a>
            <span class="badge badge-sm {{ $plan->status->badgeClass() }}">{{ $plan->status->label() }}</span>
        </p>
        @endforeach
        @if ($canPlan && ! $open)
        <form method="POST" action="{{ route('backend.development-plans.store', $analysis) }}" class="grid gap-3 items-end md:grid-cols-6">
            @csrf
            <label class="flex flex-col min-w-0 md:col-span-3"><span class="label-text text-xs font-medium mb-1">Tên kế hoạch</span>
                <input type="text" name="name" value="{{ old('name', 'Kế hoạch học tập ' . today()->addMonth()->year) }}" maxlength="200" required class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Từ ngày</span>
                <input type="date" name="start_date" value="{{ old('start_date', today()->format('Y-m-d')) }}" required class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Đến ngày</span>
                <input type="date" name="target_date" value="{{ old('target_date', today()->addYear()->format('Y-m-d')) }}" required class="input input-bordered input-sm w-full"></label>
            <button class="btn btn-primary btn-sm">Lập kế hoạch</button>
        </form>
        <p class="text-xs text-base-content/70">Mỗi năng lực "Cần củng cố" hoặc "Chưa đáp ứng" thành một mục tiêu. Năng lực chưa đủ dữ liệu phải được đánh giá trước.</p>
        @endif
    </div>
</div>
@endif

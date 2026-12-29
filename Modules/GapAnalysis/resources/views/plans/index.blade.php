@extends('layouts.backend')
@section('title', 'Kế hoạch học tập')

@section('content')
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Kế hoạch học tập</h1>
        <p class="text-sm text-base-content/70 mt-0.5">Lập từ <a href="{{ route('backend.gap-analyses.index') }}" class="link">báo cáo khoảng cách năng lực</a> của từng người. Hiện chỉ nhận người giả lập.</p>
    </div>
    <form method="GET">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()"><option value="">Tất cả</option>
                @foreach (\Modules\GapAnalysis\Enums\DevelopmentPlanStatus::cases() as $case)<option value="{{ $case->value }}" @selected($status === $case)>{{ $case->label() }}</option>@endforeach
            </select></label>
    </form>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Người học</th><th>Vị trí</th><th>Kế hoạch</th><th>Thời gian</th><th class="min-w-40">Tiến độ</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @forelse ($plans as $plan)
            @php
                $progress = $plan->progress();
            @endphp
            <tr>
                <td class="font-medium">{{ $plan->person->full_name }}</td>
                <td>{{ $plan->gapAnalysis->roleProfile->jobPosition?->name ?? '–' }}</td>
                <td><a href="{{ route('backend.development-plans.show', $plan) }}" class="link">{{ $plan->name }}</a><p class="text-xs text-base-content/70">{{ $plan->goals->count() }} mục tiêu</p></td>
                <td class="whitespace-nowrap">{{ $plan->start_date->format('d/m/Y') }} – {{ $plan->target_date->format('d/m/Y') }}</td>
                <td>@include('gapanalysis::plans._progress')</td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $plan->status->badgeClass() }}">{{ $plan->status->label() }}</span></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/70 py-8">Chưa có kế hoạch nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $plans->links() }}</div>
@endsection

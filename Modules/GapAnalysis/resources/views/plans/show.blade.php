@extends('layouts.backend')
@section('title', 'Kế hoạch học tập')

@section('content')
@php
    use Modules\Evidence\Enums\EvidenceCategory;
    use Modules\GapAnalysis\Enums\DevelopmentActivityStatus;
    use Modules\GapAnalysis\Enums\DevelopmentActivityType;
    use Modules\GapAnalysis\Enums\DevelopmentPlanStatus as PlanStatus;
    use Modules\GapAnalysis\Enums\GapCategory;

    $progress = $plan->progress();
    $draft    = $may && $plan->status === PlanStatus::Draft;
    $running  = $may && in_array($plan->status, [PlanStatus::Approved, PlanStatus::InProgress], true);
    $unknown  = $plan->gapAnalysis->items->filter(fn ($item) => in_array($item->gap_category, [GapCategory::InsufficientData, GapCategory::Expired], true));
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $plan->name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">
            {{ $plan->person->full_name }} · {{ $plan->gapAnalysis->roleProfile->jobPosition?->name ?? '–' }} ·
            <a href="{{ route('backend.gap-analyses.show', $plan->gapAnalysis) }}" class="link">Báo cáo khoảng cách</a>
        </p>
        <p class="text-sm mt-1"><span class="badge badge-sm {{ $plan->status->badgeClass() }}">{{ $plan->status->label() }}</span>
            Lập: {{ $plan->creator->name }}{{ $plan->approver ? ". Duyệt: {$plan->approver->name}, {$plan->approved_at->format('d/m/Y')}" : '' }}</p>
        @if ($plan->closed_note)
        <p class="text-sm mt-1">Lý do hủy: {{ $plan->closed_note }}</p>
        @endif
    </div>
    @if ($may && $plan->status->isOpen())
    <div class="flex flex-wrap gap-2">
        @if ($approve && $draft)
        <form method="POST" action="{{ route('backend.development-plans.approve', $plan) }}">@csrf<button class="btn btn-primary btn-sm">Duyệt kế hoạch</button></form>
        @endif
        @if ($running)
        <form method="POST" action="{{ route('backend.development-plans.reopen', $plan) }}">@csrf<button class="btn btn-outline btn-sm">Đưa về nháp để sửa</button></form>
        @endif
        @if ($plan->status === PlanStatus::InProgress)
        <form method="POST" action="{{ route('backend.development-plans.complete', $plan) }}">@csrf<button class="btn btn-primary btn-sm">Kết thúc kế hoạch</button></form>
        @endif
        <form method="POST" action="{{ route('backend.development-plans.cancel', $plan) }}" class="flex gap-1">@csrf
            <input type="text" name="note" maxlength="500" required placeholder="Lý do hủy" aria-label="Lý do hủy" class="input input-bordered input-sm w-32"><button class="btn btn-ghost btn-sm">Hủy</button></form>
    </div>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if ($draft && ! $approve)
<p class="text-sm mb-5">Kế hoạch còn nháp. Người khác, không phải người lập hoặc người vừa sửa, sẽ duyệt.</p>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4 gap-2">
        <div class="flex flex-wrap items-center justify-between gap-x-6 gap-y-2">
            <div class="grow max-w-md">@include('gapanalysis::plans._progress')</div>
            <p class="text-sm">{{ $plan->start_date->format('d/m/Y') }} – {{ $plan->target_date->format('d/m/Y') }}</p>
        </div>
        <p class="text-xs text-base-content/70">Học xong chưa làm tăng mức năng lực. Mức chỉ đổi khi minh chứng được nộp, xác minh và đánh giá lại.</p>
        @if ($unknown->isNotEmpty())
        <p class="text-xs text-base-content/70">Chưa đưa vào kế hoạch vì cần đánh giá trước: {{ $unknown->map(fn ($item) => $item->roleProfileCompetency->competency?->name ?? $item->roleProfileCompetency->competency_label)->implode('; ') }}.</p>
        @endif
    </div>
</div>

@foreach ($plan->goals as $goal)
@php
    $node  = $nodes[$goal->roleProfileCompetency->competency_id] ?? null;
    $newer = $node?->current_snapshot_id !== null && $node->current_snapshot_id !== $goal->baseline_snapshot_id ? $node->currentSnapshot?->proficiencyLevel : null;
@endphp
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="p-4 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h2 class="font-semibold">{{ $goal->label() }}</h2>
            <p class="text-sm">Từ {{ $goal->baseline_level ? "L{$goal->baseline_level}" : 'chưa đạt L1' }} lên L{{ $goal->target_level }}. Vị trí yêu cầu L{{ $goal->roleProfileCompetency->target_level }}.</p>
            @if ($newer)
            <p class="text-sm font-medium">Đánh giá lại: L{{ $newer->level_value }}, {{ $newer->level_value >= $goal->target_level ? 'đã đạt mục tiêu' : 'chưa đạt mục tiêu' }}.</p>
            @endif
        </div>
        @if ($draft)
        <div class="flex gap-2">
            <form method="POST" action="{{ route('backend.development-plans.goals.update', $goal) }}" class="flex items-center gap-2">@csrf @method('PUT')
                <label class="flex items-center gap-2 text-sm whitespace-nowrap">Mục tiêu
                    <select name="target_level" class="select select-bordered select-xs w-16" onchange="this.form.submit()">
                        @for ($level = ($goal->baseline_level ?? 0) + 1; $level <= 5; $level++)<option value="{{ $level }}" @selected($level === $goal->target_level)>L{{ $level }}</option>@endfor
                    </select></label></form>
            @if ($plan->goals->count() > 1)
            <form method="POST" action="{{ route('backend.development-plans.goals.destroy', $goal) }}" onsubmit="return confirm('Bỏ mục tiêu này cùng các hoạt động của nó?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs">Bỏ mục tiêu</button></form>
            @endif
        </div>
        @endif
    </div>
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead><tr><th>Hoạt động</th><th>Kết quả cần đạt</th><th>Minh chứng cần nộp</th><th>Thời gian</th><th>Tiến độ</th><th></th></tr></thead>
            <tbody>
                @forelse ($goal->activities as $activity)
                <tr>
                    <td class="min-w-56">{{ $activity->name }}<p class="text-xs text-base-content/70">{{ $activity->type->label() }}{{ $activity->provider ? ", {$activity->provider->name}" : '' }}{{ $activity->training_order_id ? ', theo đơn đặt hàng' : '' }}</p></td>
                    <td class="min-w-40">{{ $activity->expected_result }}</td>
                    <td>{{ $activity->expected_evidence->label() }}</td>
                    <td class="whitespace-nowrap">{{ $activity->start_date->format('d/m/Y') }} – {{ $activity->due_date->format('d/m/Y') }}</td>
                    <td><span class="badge badge-sm whitespace-nowrap {{ $activity->status->badgeClass() }}">{{ $activity->status->label() }}</span>
                        @if ($plan->status->isOpen() && $activity->isOverdue())
                        <p class="text-xs font-semibold whitespace-nowrap">Quá hạn</p>
                        @endif
                    </td>
                    <td class="text-right">
                        <div class="flex justify-end gap-1">
                        @if ($running)
                            @foreach ($activity->status->next() as $next)
                            <form method="POST" action="{{ route('backend.development-plans.activities.update', $activity) }}">@csrf @method('PUT')
                                <input type="hidden" name="status" value="{{ $next->value }}"><button class="btn btn-xs whitespace-nowrap {{ $next === DevelopmentActivityStatus::Cancelled ? 'btn-ghost' : 'btn-outline' }}">{{ $next->action() }}</button></form>
                            @endforeach
                        @elseif ($draft && $activity->status === DevelopmentActivityStatus::Planned)
                            <form method="POST" action="{{ route('backend.development-plans.activities.destroy', $activity) }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs">Xóa</button></form>
                        @endif
                        </div>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-base-content/70 py-6">Chưa có hoạt động. Mỗi mục tiêu cần ít nhất một hoạt động trước khi duyệt.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if ($draft)
    <details class="border-t border-base-200 p-4" @if (old('goal') === $goal->id) open @endif>
        <summary class="cursor-pointer text-sm font-medium">Thêm hoạt động</summary>
        @php
            $value = fn (string $key, $default = null) => old('goal') === $goal->id ? old($key, $default) : $default;
        @endphp
        <form method="POST" action="{{ route('backend.development-plans.activities.store', $goal) }}" class="grid gap-3 items-end md:grid-cols-6 mt-3" x-data="{ type: @js($value('type', 'course')) }">
            @csrf
            <input type="hidden" name="goal" value="{{ $goal->id }}">
            <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Loại</span>
                <select name="type" x-model="type" class="select select-bordered select-sm w-full">
                    @foreach (DevelopmentActivityType::cases() as $case)<option value="{{ $case->value }}">{{ $case->label() }}</option>@endforeach
                </select></label>
            <label class="flex flex-col min-w-0 md:col-span-4" x-show="type === 'course'"><span class="label-text text-xs font-medium mb-1">Khóa học của cơ sở đào tạo cho nghề này</span>
                <select name="course" class="select select-bordered select-sm w-full"><option value="">{{ $courses === [] ? 'Chưa có cơ sở nào dạy nghề này, hãy nhập tên' : 'Không chọn, tự nhập tên' }}</option>
                    @foreach ($courses as $key => $label)<option value="{{ $key }}" @selected($value('course') === $key)>{{ $label }}</option>@endforeach
                </select></label>
            <label class="flex flex-col md:col-span-6"><span class="label-text text-xs font-medium mb-1">Tên hoạt động, mô-đun (bỏ trống thì lấy tên khóa học đã chọn)</span>
                <input type="text" name="name" value="{{ $value('name') }}" maxlength="300" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col md:col-span-4"><span class="label-text text-xs font-medium mb-1">Kết quả cần đạt</span>
                <input type="text" name="expected_result" value="{{ $value('expected_result') }}" maxlength="500" required class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Minh chứng cần nộp</span>
                <select name="expected_evidence" class="select select-bordered select-sm w-full">
                    @foreach (EvidenceCategory::cases() as $case)<option value="{{ $case->value }}" @selected($value('expected_evidence') === $case->value)>{{ $case->label() }}</option>@endforeach
                </select></label>
            @foreach (['start_date' => 'Bắt đầu', 'due_date' => 'Hạn xong'] as $field => $label)
            <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">{{ $label }}</span>
                <input type="date" name="{{ $field }}" value="{{ $value($field, ($field === 'start_date' ? $plan->start_date : $plan->target_date)->format('Y-m-d')) }}" min="{{ $plan->start_date->format('Y-m-d') }}" max="{{ $plan->target_date->format('Y-m-d') }}" required class="input input-bordered input-sm w-full"></label>
            @endforeach
            <div class="flex justify-end md:col-span-2"><button class="btn btn-primary btn-sm">Thêm</button></div>
        </form>
    </details>
    @endif
</div>
@endforeach
@endsection

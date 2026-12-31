@extends('layouts.backend')
@section('title', 'Phân tích khoảng cách năng lực')

@php
    $categoryColors = [
        'met'                 => '#22c55e',
        'needs_reinforcement' => '#eab308',
        'unmet'               => '#ef4444',
        'insufficient_data'   => '#9ca3af',
        'expired'             => '#f97316',
    ];
@endphp

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Phân tích khoảng cách năng lực</h1>
        <p class="text-sm text-base-content/50 mt-0.5">So sánh trạng thái hiện tại (Bản sao số) với mục tiêu vị trí</p>
    </div>
    <div class="flex gap-2">
        @can('gap_dev.manage')<a href="{{ route('backend.gap-summaries.index') }}" class="btn btn-outline btn-sm">Tổng hợp theo vị trí</a>@endcan
        <button type="button" class="btn btn-primary btn-sm" onclick="run_analysis_modal.showModal()">+ Chạy phân tích</button>
    </div>
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

    @if ($cycle)
    <div class="alert py-2 px-4 mb-4 text-sm flex flex-wrap justify-between gap-2">
        <span>Chỉ hiện người trong đợt <strong>{{ $cycle->name }}</strong>.</span>
        <span class="flex gap-3"><a href="{{ route('backend.appraisal-cycles.dashboard', $cycle) }}" class="link">Về đợt đánh giá</a><a href="{{ route('backend.gap-analyses.index') }}" class="link">Bỏ lọc</a></span>
    </div>
    @endif

<dialog id="run_analysis_modal" class="modal">
    <div class="modal-box max-w-md">
        <h3 class="font-semibold text-lg mb-4">Chạy phân tích khoảng cách</h3>
        <form method="POST" action="{{ route('backend.gap-analyses.run') }}">
            @csrf
            @if($eligiblePersons->count() > 1 || auth()->user()->can('gap_dev.manage'))
            <div class="form-control mb-4">
                <label class="label py-0 pb-1"><span class="label-text text-xs">Nhân sự</span></label>
                <select name="person_id" class="select select-bordered select-sm w-full">
                    <option value="">— Chọn —</option>
                    @foreach($eligiblePersons as $p)
                    <option value="{{ $p['person_id'] }}">{{ $p['name'] }}</option>
                    @endforeach
                </select>
            </div>
            @else
            <p class="text-xs text-base-content/50 mb-4">Phân tích sẽ chạy cho chính bạn, dựa trên Hồ sơ vị trí hiện tại.</p>
            @endif
            <div class="modal-action">
                <button type="button" class="btn btn-ghost btn-sm" onclick="run_analysis_modal.close()">Hủy</button>
                <button type="submit" class="btn btn-primary btn-sm">Chạy phân tích</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Nhân sự</th>
                    <th>Hồ sơ vị trí</th>
                    <th>Thời điểm phân tích</th>
                    <th>Tổng quan</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($analyses as $analysis)
                @php
                    $counts = $analysis->items->groupBy(fn($i) => $i->gap_category->value)->map->count();
                    $total = $analysis->items->count();
                    $summaryTip = collect(\Modules\GapAnalysis\Enums\GapCategory::cases())
                        ->filter(fn($c) => ($counts[$c->value] ?? 0) > 0)
                        ->map(fn($c) => $c->label() . ': ' . $counts[$c->value])
                        ->implode(' · ');
                @endphp
                <tr class="hover cursor-pointer" onclick="window.location='{{ route('backend.gap-analyses.show', $analysis) }}'">
                    <td class="font-medium">{{ $analysis->person->full_name }}</td>
                    <td class="text-xs">{{ $analysis->roleProfile->jobPosition->name ?? '—' }}</td>
                    <td class="text-xs">{{ $analysis->analyzed_at->format('d/m/Y H:i') }}</td>
                    <td class="min-w-40">
                        @if($total > 0)
                        <div class="tooltip w-full" data-tip="{{ $summaryTip }}">
                            <div class="flex w-full h-3 rounded overflow-hidden bg-base-200">
                                @foreach(\Modules\GapAnalysis\Enums\GapCategory::cases() as $cat)
                                    @if(($counts[$cat->value] ?? 0) > 0)
                                    <div style="width: {{ ($counts[$cat->value] / $total) * 100 }}%; background-color: {{ $categoryColors[$cat->value] }}"></div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                        @else
                        <span class="text-xs text-base-content/30">—</span>
                        @endif
                    </td>
                    <td class="text-right">
                        <a href="{{ route('backend.gap-analyses.show', $analysis) }}" class="btn btn-ghost btn-xs">Xem báo cáo</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center text-base-content/40 py-6">Chưa có báo cáo nào — bấm "+ Chạy phân tích" để bắt đầu.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

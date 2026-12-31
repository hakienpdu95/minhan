@extends('layouts.backend')
@section('title', 'Báo cáo khoảng cách năng lực')

@section('crumb', $analysis->person->full_name)

@section('content')

@php
    $items = $analysis->items;
    $count = $items->count();
    $showRadar = $count >= 3;

    if ($showRadar) {
        $cx = 110; $cy = 110; $r = 90;
        $axisPoints = $items->values()->map(function ($item, $i) use ($count, $cx, $cy, $r) {
            $angle = (M_PI * 2 * $i / $count) - (M_PI / 2);
            $target = $item->roleProfileCompetency->target_level;
            $current = $item->currentSnapshot?->levelValue();

            $targetRadius = ($target / 5) * $r;
            $currentRadius = $current !== null ? ($current / 5) * $r : 0;

            return [
                'label'          => $item->roleProfileCompetency->competency->name ?? $item->roleProfileCompetency->competency_label,
                'label_x'        => $cx + ($r + 16) * cos($angle),
                'label_y'        => $cy + ($r + 16) * sin($angle),
                'target_x'       => $cx + $targetRadius * cos($angle),
                'target_y'       => $cy + $targetRadius * sin($angle),
                'current_x'      => $cx + $currentRadius * cos($angle),
                'current_y'      => $cy + $currentRadius * sin($angle),
                'is_insufficient'=> $current === null,
            ];
        });
        $targetPolygon  = $axisPoints->map(fn ($p) => $p['target_x'] . ',' . $p['target_y'])->implode(' ');
        $currentPolygon = $axisPoints->map(fn ($p) => $p['current_x'] . ',' . $p['current_y'])->implode(' ');
    }
@endphp

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $analysis->person->full_name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            So với Hồ sơ vị trí: {{ $analysis->roleProfile->jobPosition->name ?? '—' }} ({{ $analysis->roleProfile->version }})
            · Phân tích lúc {{ $analysis->analyzed_at->format('d/m/Y H:i') }}
            · <span class="badge badge-sm {{ $analysis->status->badgeClass() }}">{{ $analysis->status->label() }}</span>
        </p>
    </div>
    <a href="{{ route('backend.gap-analyses.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if($showRadar)
<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body items-center">
        <p class="text-xs font-medium text-base-content/60 self-start mb-2">Tổng quan — Hiện tại vs Mục tiêu</p>
        <svg viewBox="0 0 220 220" class="w-full max-w-xs">
            @foreach([1,2,3,4,5] as $ring)
            <circle cx="110" cy="110" r="{{ ($ring / 5) * 90 }}" fill="none" stroke="currentColor" class="text-base-300" stroke-width="0.5"/>
            @endforeach
            @foreach($axisPoints as $p)
            <line x1="110" y1="110" x2="{{ $p['label_x'] }}" y2="{{ $p['label_y'] }}" stroke="currentColor" class="text-base-300" stroke-width="0.5"/>
            @endforeach

            <polygon points="{{ $targetPolygon }}" fill="none" stroke="currentColor" class="text-warning" stroke-width="1.5" stroke-dasharray="3"/>
            <polygon points="{{ $currentPolygon }}" fill="currentColor" class="text-primary/20" stroke="currentColor" stroke-width="2" style="color: var(--color-primary, #4f46e5)"/>

            @foreach($axisPoints as $p)
            <circle cx="{{ $p['current_x'] }}" cy="{{ $p['current_y'] }}" r="3" class="{{ $p['is_insufficient'] ? 'fill-neutral' : 'fill-primary' }}"/>
            @endforeach

            @foreach($axisPoints as $p)
            <text x="{{ $p['label_x'] }}" y="{{ $p['label_y'] }}" text-anchor="middle" class="text-[8px] fill-current text-base-content/60">{{ \Illuminate\Support\Str::limit($p['label'], 14) }}</text>
            @endforeach
        </svg>
        <p class="text-[11px] text-base-content/40 text-center mt-1">
            <span class="text-primary">■</span> Hiện tại &nbsp; <span class="text-warning">┅</span> Mục tiêu &nbsp;
            <span class="text-base-content/40">— điểm nằm ở tâm có thể là "Chưa đủ dữ liệu", không phải điểm 0</span>
        </p>
    </div>
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Năng lực</th>
                    <th>Mức độ (Hiện tại → Mục tiêu)</th>
                    <th>Trạng thái</th>
                    <th class="text-right">Chênh lệch</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                @php
                    $rpc = $item->roleProfileCompetency;
                    $currentLevel = $item->currentSnapshot?->proficiencyLevel;
                    $currentValue = $item->currentSnapshot?->levelValue();
                @endphp
                <tr>
                    <td class="font-medium">{{ $rpc->competency->name ?? $rpc->competency_label }}@if($currentValue === 0)<span class="block text-xs font-normal text-error">Chưa đạt L1</span>@endif</td>
                    <td>
                        <div class="tooltip" data-tip="Hiện tại {{ $item->currentSnapshot?->levelLabel() ?? 'chưa đủ dữ liệu' }} / Mục tiêu L{{ $rpc->target_level }}">
                            <div class="flex gap-0.5">
                                @for ($i = 1; $i <= 5; $i++)
                                @php
                                    $filled = $currentValue !== null && $i <= $currentValue;
                                    $withinTarget = $i <= $rpc->target_level;
                                @endphp
                                <div class="w-4 h-4 rounded-sm {{ $filled ? 'bg-success' : ($withinTarget ? 'border-2 border-warning' : 'border border-base-300') }}"></div>
                                @endfor
                            </div>
                        </div>
                    </td>
                    <td>
                        <span class="badge badge-sm {{ $item->gap_category->badgeClass() }}">{{ $item->gap_category->label() }}</span>
                        @if($item->confidence_status === 'low_confidence')
                        <span class="tooltip" data-tip="Mức độ tin cậy chưa cao. Cần bổ sung minh chứng để xác thực kết quả này."><span class="badge badge-sm badge-warning cursor-help">⚠ C{{ $item->currentSnapshot?->confidence_level }}</span></span>
                        @endif
                    </td>
                    <td class="text-right text-xs">{{ $item->numeric_gap !== null ? ($item->numeric_gap > 0 ? '-' . $item->numeric_gap : '+' . abs($item->numeric_gap)) : '—' }}</td>
                    <td class="text-right">
                        @if($item->missingRequirements->isNotEmpty())
                        <button type="button" class="btn btn-ghost btn-xs missing-toggle" data-target="missing-{{ $item->id }}">
                            {{ $item->missingRequirements->count() }} tiêu chí chưa đạt
                        </button>
                        @elseif($item->gap_category->value === 'insufficient_data' && $isSubjectViewer)
                        <a href="{{ route('backend.evidences.create') }}" class="btn btn-primary btn-xs">Nộp thêm minh chứng</a>
                        @endif
                    </td>
                </tr>
                @if($item->missingRequirements->isNotEmpty())
                <tr class="missing-row hidden" id="missing-{{ $item->id }}">
                    <td colspan="5" class="bg-base-200/40">
                        <ul class="text-xs py-2 space-y-1.5">
                            @foreach($item->missingRequirements as $req)
                            <li class="flex items-start gap-1.5">
                                <span class="text-error">❌</span>
                                <span><span class="font-medium">Tiêu chí chưa đạt:</span> {{ $req->description }}</span>
                            </li>
                            @endforeach
                        </ul>
                        @if($isSubjectViewer)
                        <a href="{{ route('backend.evidences.create') }}" class="btn btn-primary btn-xs mb-2">Nộp thêm minh chứng</a>
                        @endif
                    </td>
                </tr>
                @endif
                @empty
                <tr><td colspan="5" class="text-center text-base-content/40 py-6">Không có năng lực bắt buộc nào trong Hồ sơ vị trí này.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script>
document.querySelectorAll('.missing-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
        document.getElementById(btn.dataset.target)?.classList.toggle('hidden');
    });
});
</script>

@endsection

@extends('layouts.backend')
@section('title', 'Tổng quan đánh giá — ' . $person->full_name)

@section('content')

@php
    $count = $rows->count();
    $showRadar = $count >= 3;

    if ($showRadar) {
        $cx = 110; $cy = 110; $r = 90;
        $maxLevel = 5;
        $axisPoints = $rows->values()->map(function ($row, $i) use ($count, $cx, $cy, $r, $maxLevel) {
            $angle = (M_PI * 2 * $i / $count) - (M_PI / 2);
            $target = $row['target_level'];
            $final = $row['final_score'];

            $targetRadius = $target !== null ? (min($target, $maxLevel) / $maxLevel) * $r : 0;
            $finalRadius = $final !== null ? (min($final, $maxLevel) / $maxLevel) * $r : 0;

            return [
                'label'       => $row['competency']->name ?? '—',
                'label_x'     => $cx + ($r + 16) * cos($angle),
                'label_y'     => $cy + ($r + 16) * sin($angle),
                'target_x'    => $cx + $targetRadius * cos($angle),
                'target_y'    => $cy + $targetRadius * sin($angle),
                'final_x'     => $cx + $finalRadius * cos($angle),
                'final_y'     => $cy + $finalRadius * sin($angle),
                'is_missing'  => $final === null,
            ];
        });
        $targetPolygon = $axisPoints->map(fn ($p) => $p['target_x'] . ',' . $p['target_y'])->implode(' ');
        $finalPolygon  = $axisPoints->map(fn ($p) => $p['final_x'] . ',' . $p['final_y'])->implode(' ');
    }
@endphp

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $person->full_name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $cycle->name }} · So với Hồ sơ vị trí: {{ $roleProfile?->jobPosition->name ?? '—' }}
        </p>
    </div>
    <a href="{{ route('backend.appraisal-cycles.dashboard', $cycle) }}" class="btn btn-ghost btn-sm">Quay lại giám sát</a>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
    @if($showRadar)
    <div class="card bg-base-100 shadow-sm border border-base-200 lg:col-span-2">
        <div class="card-body items-center">
            <p class="text-xs font-medium text-base-content/60 self-start mb-2">Tổng quan mức độ năng lực</p>
            <svg viewBox="0 0 220 220" class="w-full max-w-xs">
                @foreach([1,2,3,4,5] as $ring)
                <circle cx="110" cy="110" r="{{ ($ring / 5) * 90 }}" fill="none" stroke="currentColor" class="text-base-300" stroke-width="0.5"/>
                @endforeach
                @foreach($axisPoints as $p)
                <line x1="110" y1="110" x2="{{ $p['label_x'] }}" y2="{{ $p['label_y'] }}" stroke="currentColor" class="text-base-300" stroke-width="0.5"/>
                @endforeach

                <polygon points="{{ $targetPolygon }}" fill="none" stroke="currentColor" class="text-warning" stroke-width="1.5" stroke-dasharray="3"/>
                <polygon points="{{ $finalPolygon }}" fill="currentColor" class="text-primary/20" stroke="currentColor" stroke-width="2" style="color: var(--color-primary, #4f46e5)"/>

                @foreach($axisPoints as $p)
                <circle cx="{{ $p['final_x'] }}" cy="{{ $p['final_y'] }}" r="3" class="{{ $p['is_missing'] ? 'fill-neutral' : 'fill-primary' }}"/>
                @endforeach

                @foreach($axisPoints as $p)
                <text x="{{ $p['label_x'] }}" y="{{ $p['label_y'] }}" text-anchor="middle" class="text-[8px] fill-current text-base-content/60">{{ \Illuminate\Support\Str::limit($p['label'], 14) }}</text>
                @endforeach
            </svg>
            <p class="text-[11px] text-base-content/40 text-center mt-1">
                <span class="text-primary">■</span> Điểm cuối cùng &nbsp; <span class="text-warning">┅</span> Mục tiêu vị trí
            </p>
        </div>
    </div>
    @endif

    <div class="card bg-base-100 shadow-sm border border-base-200 {{ $showRadar ? '' : 'lg:col-span-3' }}">
        <div class="card-body items-center justify-center text-center">
            <div class="radial-progress text-primary" style="--value:{{ $attainmentPct ?? 0 }}; --size:6rem;" role="progressbar">
                {{ $attainmentPct !== null ? $attainmentPct . '%' : '—' }}
            </div>
            <p class="text-xs text-base-content/50 mt-2">Đáp ứng yêu cầu vị trí</p>
            <p class="text-sm font-semibold mt-1">{{ $overallScore !== null ? $overallScore . '/5' : 'Chưa có dữ liệu' }}</p>
        </div>
    </div>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Năng lực</th>
                    <th class="text-right">Mục tiêu</th>
                    <th class="text-right">Tự đánh giá</th>
                    <th class="text-right">Đánh giá viên</th>
                    <th class="text-right">Điểm cuối cùng</th>
                    <th class="text-right">Khoảng cách</th>
                    <th>Trạng thái</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                <tr>
                    <td class="font-medium">{{ $row['competency']->name ?? '—' }}</td>
                    <td class="text-right text-xs">{{ $row['target_level'] !== null ? 'L' . $row['target_level'] : '—' }}</td>
                    <td class="text-right text-xs">{{ $row['self_score'] ?? '—' }}</td>
                    <td class="text-right text-xs">{{ $row['assessor_score'] ?? '—' }}</td>
                    <td class="text-right text-xs font-semibold">{{ $row['final_score'] ?? '—' }}</td>
                    <td class="text-right text-xs">{{ $row['gap'] !== null ? ($row['gap'] >= 0 ? '+' : '') . $row['gap'] : '—' }}</td>
                    <td><span class="badge badge-sm {{ $row['status']['badge'] }}">{{ $row['status']['label'] }}</span></td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-base-content/40 py-6">Chưa có kết quả chấm điểm nào đã hoàn tất cho nhân sự này trong đợt.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<p class="text-[11px] text-base-content/40 mt-3">
    Thang điểm 1-5 (L1-L5) theo Khung năng lực. Đạt yêu cầu: Khoảng cách ≥ 0 · Gần đạt: -1 ≤ Khoảng cách &lt; 0 · Chưa đạt: Khoảng cách &lt; -1.
</p>

@endsection

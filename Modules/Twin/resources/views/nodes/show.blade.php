@extends('layouts.backend')
@section('title', 'Lịch sử Bản sao số')

@section('content')

@php
    $ascending = $snapshots->sortBy('version_number')->values();
    $count = $ascending->count();
    $chartW = max(1, $count - 1) * 90 + 60;
    $chartH = 130;
    $points = $ascending->map(function ($s, $i) use ($chartW, $chartH, $count) {
        $x = $count > 1 ? 30 + $i * (($chartW - 60) / max(1, $count - 1)) : $chartW / 2;
        $score = $s->numeric_score !== null ? (float) $s->numeric_score : null;
        $y = $score !== null ? 110 - ($score / 5) * 90 : 110;
        return ['x' => $x, 'y' => $y, 'score' => $score, 'version' => $s->version_number - 1, 'isM0' => $score === null];
    });
    $currentLevel = $node->currentSnapshot?->proficiencyLevel?->level_value;
    $targetLevel = $targetCompetency?->target_level;
@endphp

<div class="flex items-center justify-between mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $node->person->full_name }} — {{ $node->competency->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Trục thời gian phiên bản — T{{ $snapshots->count() - 1 }} (hiện hành) ở trên, T0 (gốc) ở dưới, không ghi đè</p>
    </div>
    <a href="{{ url()->previous() }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if($targetCompetency !== null && $currentLevel !== null)
<div class="alert py-2 px-4 mb-4 text-sm {{ $currentLevel >= $targetLevel ? 'bg-success/10 border-success/30' : 'bg-warning/10 border-warning/30' }}">
    Mục tiêu vị trí yêu cầu <strong>M{{ $targetLevel }}</strong>, hiện tại đang ở <strong>M{{ $currentLevel }}</strong>
    @if($currentLevel >= $targetLevel) — đã đạt/vượt kỳ vọng. @else — còn cách {{ $targetLevel - $currentLevel }} mức so với mục tiêu. @endif
</div>
@elseif($targetCompetency !== null && $currentLevel === null)
<div class="alert bg-neutral/10 border-neutral/30 py-2 px-4 mb-4 text-sm">
    Mục tiêu vị trí yêu cầu <strong>M{{ $targetLevel }}</strong> — hiện chưa đủ dữ liệu để xác định mức đạt được (M0).
</div>
@endif

@if($count > 0)
<div class="card bg-base-100 shadow-sm border border-base-200 mb-4">
    <div class="card-body py-4">
        <p class="text-xs font-medium text-base-content/60 mb-2">Xu hướng điểm số qua các phiên bản</p>
        <svg viewBox="0 0 {{ $chartW }} {{ $chartH }}" class="w-full h-32">
            <line x1="30" y1="20" x2="30" y2="110" stroke="currentColor" class="text-base-300" stroke-width="1"/>
            <line x1="30" y1="110" x2="{{ $chartW - 20 }}" y2="110" stroke="currentColor" class="text-base-300" stroke-width="1"/>
            <text x="4" y="24" class="text-[9px] fill-current text-base-content/40">M5</text>
            <text x="4" y="114" class="text-[9px] fill-current text-base-content/40">M0</text>

            @if($count > 1)
            @foreach($points as $i => $p)
                @continue($i === 0)
                @php $prev = $points[$i - 1]; @endphp
                <line x1="{{ $prev['x'] }}" y1="{{ $prev['y'] }}" x2="{{ $p['x'] }}" y2="{{ $p['y'] }}"
                      stroke="currentColor" class="{{ $p['isM0'] || $prev['isM0'] ? 'text-base-300' : 'text-primary' }}"
                      stroke-width="2" stroke-dasharray="{{ $p['isM0'] || $prev['isM0'] ? '4' : '0' }}"/>
            @endforeach
            @endif

            @foreach($points as $i => $p)
            <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="4"
                    class="{{ $p['isM0'] ? 'fill-neutral' : 'fill-primary' }}"/>
            <text x="{{ $p['x'] }}" y="125" text-anchor="middle" class="text-[9px] fill-current text-base-content/40">T{{ $p['version'] }}</text>
            <text x="{{ $p['x'] }}" y="{{ $p['y'] - 8 }}" text-anchor="middle" class="text-[9px] font-semibold fill-current text-base-content/70">{{ $p['isM0'] ? 'M0' : $p['score'] }}</text>
            @endforeach
        </svg>
    </div>
</div>
@endif

<div class="relative pl-8">
    @if($snapshots->isNotEmpty())
    <div class="absolute left-[11px] top-2 bottom-2 w-0.5 bg-base-300"></div>
    @endif

    <div class="space-y-5">
        @foreach($snapshots as $i => $snapshot)
        @php
            $isCurrent = $snapshot->status->value === 'active';
            $sourceForm = $snapshot->triggerEvent?->sourceAppraisalForm();
        @endphp
        <div class="relative">
            <span class="absolute -left-8 top-4 w-5 h-5 rounded-full border-4 flex items-center justify-center
                         {{ $isCurrent ? 'border-primary bg-primary' : 'border-base-300 bg-base-100' }}"></span>

            <div class="card bg-base-100 shadow-sm border {{ $isCurrent ? 'border-primary' : 'border-base-200' }}">
                <div class="card-body">
                    @if($sourceForm)
                    <p class="text-xs text-base-content/60 mb-2 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-base-content/30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        Trạng thái thay đổi do: <span class="badge badge-xs {{ $sourceForm->assignment->assessment_method->badgeClass() }}">{{ $sourceForm->assignment->assessment_method->label() }}</span>
                        {{ $sourceForm->assignment->assessor->full_name }} vừa nộp phiếu đánh giá
                    </p>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="badge badge-lg badge-outline">T{{ $snapshot->version_number - 1 }}</span>
                            @if($snapshot->proficiencyLevel)
                            <div class="tooltip" data-tip="{{ $snapshot->proficiencyLevel->general_behavior }}">
                                <span class="badge badge-success cursor-help">{{ $snapshot->proficiencyLevel->level_code }}</span>
                            </div>
                            @else
                            <span class="badge badge-neutral badge-lg">M0 — Chưa đủ dữ liệu</span>
                            @endif
                            <span class="text-xs text-base-content/50 flex items-center gap-1">
                                Điểm: {{ $snapshot->numeric_score ?? '—' }} · Tin cậy:
                                @if($snapshot->confidence_level)
                                <span class="tooltip" data-tip="Mức tin cậy tổng hợp lấy giá trị THẤP NHẤT trong các nguồn chấm — {{ ['1' => 'Thấp (dựa trên cảm tính/quan sát gián tiếp)', '2' => 'Trung bình (có minh chứng nhưng chưa đầy đủ)', '3' => 'Cao (minh chứng rõ ràng, đầy đủ, đã xác thực)'][(string) $snapshot->confidence_level] ?? '' }}">
                                    <span class="cursor-help underline decoration-dotted">C{{ $snapshot->confidence_level }}</span>
                                </span>
                                @else
                                —
                                @endif
                            </span>
                        </div>
                        <span class="badge badge-sm {{ $snapshot->status->badgeClass() }}">{{ $snapshot->status->label() }}</span>
                    </div>

                    @unless($snapshot->proficiencyLevel)
                    <p class="text-xs text-base-content/40 italic mt-1">Chưa đủ dữ liệu — không phải điểm phạt, cần bổ sung thêm minh chứng hoặc chờ chấm điểm từ các nguồn khác.</p>
                    @endunless

                    <p class="text-xs text-base-content/40 mt-1">
                        Chốt lúc {{ $snapshot->triggerEvent?->processed_at?->format('d/m/Y H:i:s') ?? $snapshot->created_at->format('d/m/Y H:i:s') }} ·
                        Quy tắc {{ $snapshot->scoringRuleVersion->version_number ?? '—' }} ·
                        Hash <code class="text-[10px]">{{ substr($snapshot->snapshot_hash, 0, 16) }}…</code>
                    </p>

                    @if($snapshot->inputs->isNotEmpty())
                    <div class="mt-3 space-y-1">
                        <p class="text-xs font-medium text-base-content/60">Tổng hợp từ:</p>
                        @foreach($snapshot->inputs as $input)
                        @php $result = $input->criterionResult; @endphp
                        <div class="flex items-center justify-between text-xs bg-base-200/60 rounded-md px-2.5 py-1.5">
                            <span>
                                <span class="badge badge-xs {{ $result?->form?->assignment?->assessment_method?->badgeClass() }}">{{ $result?->form?->assignment?->assessment_method?->label() ?? '—' }}</span>
                                {{ $result?->form?->assignment?->assessor?->full_name ?? '—' }}
                                @if($result?->is_insufficient_data)
                                <span class="text-warning">— Chưa đủ dữ liệu</span>
                                @else
                                — {{ $result?->numeric_score }} điểm, C{{ $result?->confidence_level }}
                                @endif
                            </span>
                            <span class="text-base-content/40">trọng số {{ number_format($input->contribution_weight * 100, 0) }}%</span>
                        </div>
                        @endforeach
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endforeach

        @if($snapshots->isEmpty())
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="text-center text-base-content/40 py-10">Chưa có phiên bản nào.</div>
        </div>
        @endif
    </div>
</div>

@endsection

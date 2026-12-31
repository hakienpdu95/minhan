@extends('layouts.backend')
@section('title', 'Lịch sử Bản sao số')

@section('crumb', $node->person->full_name . ' – ' . $node->competency->name)

@section('content')

@php
    $ascending = $snapshots->sortBy('version_number')->values();
    $count = $ascending->count();
    $miniW = max(1, $count - 1) * 40 + 20;
    $miniPoints = $ascending->map(function ($s, $i) use ($miniW, $count) {
        $x = $count > 1 ? 10 + $i * (($miniW - 20) / max(1, $count - 1)) : $miniW / 2;
        $score = $s->numeric_score !== null ? (float) $s->numeric_score : null;
        $y = $score !== null ? 46 - ($score / 5) * 36 : 46;
        return ['x' => $x, 'y' => $y, 'isEmpty' => $score === null];
    });

    $current = $node->currentSnapshot;
    $targetLevel = $targetCompetency?->target_level;
    $currentLevel = $current?->levelValue(); // 0 = chưa đạt L1

    $gapLabel = null; $gapClass = 'badge-neutral';
    if ($targetLevel !== null) {
        if ($currentLevel === null) {
            $gapLabel = 'Chưa đủ dữ liệu'; $gapClass = 'badge-neutral';
        } elseif ($currentLevel >= $targetLevel) {
            $gapLabel = 'Đạt kỳ vọng'; $gapClass = 'badge-success';
        } else {
            $gapLabel = 'Dưới kỳ vọng ' . ($targetLevel - $currentLevel) . ' mức'; $gapClass = 'badge-warning';
        }
    }

    $recommendation = match(true) {
        $current === null => 'Chưa có Bản sao số nào — cần ít nhất 1 phiếu đánh giá đã được chốt.',
        $current->has_invalidated_inputs => 'Một phần minh chứng làm căn cứ cho điểm này đã bị thu hồi/hết hạn — cần chuyên gia đánh giá lại để xác nhận điểm số vẫn còn đúng.',
        $currentLevel === 0 => 'Đã chấm và chưa đạt cấp thấp nhất (L1) — cần bồi dưỡng từ mức cơ bản.',
        $current->proficiencyLevel === null => 'Chưa đủ dữ liệu để xếp cấp độ — cần bổ sung minh chứng và hoàn tất thêm phiếu đánh giá để xác định mức năng lực.',
        $current->confidence_level !== null && $current->confidence_level < 3 => 'Độ tin cậy đang ở C' . $current->confidence_level . ' — bổ sung thêm minh chứng đã xác thực để nâng lên C3.',
        $targetLevel !== null && $currentLevel !== null && $currentLevel < $targetLevel => 'Đang dưới mục tiêu vị trí ' . ($targetLevel - $currentLevel) . ' mức — cần lộ trình phát triển thêm.',
        default => 'Đang đáp ứng tốt yêu cầu — duy trì và cập nhật minh chứng định kỳ.',
    };
@endphp

<div class="flex items-center justify-between mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $node->person->full_name }} — {{ $node->competency->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Theo các đợt đánh giá của {{ $node->organization->name }}. Kết quả cũ không bị ghi đè</p>
    </div>
    <a href="{{ url()->previous() }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <p class="text-xs text-base-content/50 mb-1">Điểm hiện hành</p>
                <p class="text-3xl font-bold text-base-content">
                    {{ $current?->numeric_score ?? '—' }}
                    <span class="text-lg font-semibold text-base-content/60">({{ $current?->levelLabel() ?? 'chưa đủ dữ liệu' }})</span>
                </p>
                <p class="text-xs text-base-content/50 mt-3 mb-1">Độ tin cậy</p>
                <p class="text-xl font-semibold">
                    {{ $current?->confidence_level ? 'C' . $current->confidence_level : '—' }}
                    <span class="text-sm font-normal text-base-content/50">({{ ['1' => 'Thấp', '2' => 'Trung bình', '3' => 'Cao'][(string) $current?->confidence_level] ?? '—' }})</span>
                </p>
                @if($gapLabel)
                <span class="badge {{ $gapClass }} mt-3">{{ $gapLabel }}@if($targetLevel !== null) — mục tiêu L{{ $targetLevel }} @endif</span>
                @endif
                @if($current?->has_invalidated_inputs)
                <div class="mt-2">
                    <span class="badge badge-error gap-1">⚠️ Dữ liệu có rủi ro</span>
                    <p class="text-[11px] text-error/80 mt-1">Chứa minh chứng đã bị thu hồi/hết hạn</p>
                </div>
                @endif
            </div>

            <div class="flex flex-col justify-center items-center">
                <p class="text-xs text-base-content/50 mb-1 self-start">Xu hướng ({{ $count }} phiên bản)</p>
                @if($count > 0)
                <svg viewBox="0 0 {{ $miniW }} 52" class="w-full max-w-[220px] h-14">
                    @if($count > 1)
                    @foreach($miniPoints as $i => $p)
                        @continue($i === 0)
                        @php $prev = $miniPoints[$i - 1]; @endphp
                        <line x1="{{ $prev['x'] }}" y1="{{ $prev['y'] }}" x2="{{ $p['x'] }}" y2="{{ $p['y'] }}"
                              stroke="currentColor" class="{{ $p['isEmpty'] || $prev['isEmpty'] ? 'text-base-300' : 'text-primary' }}" stroke-width="2"/>
                    @endforeach
                    @endif
                    @foreach($miniPoints as $p)
                    <circle cx="{{ $p['x'] }}" cy="{{ $p['y'] }}" r="3" class="{{ $p['isEmpty'] ? 'fill-neutral' : 'fill-primary' }}"/>
                    @endforeach
                </svg>
                @endif
            </div>

            <div class="bg-base-200/60 rounded-lg p-3">
                <p class="text-xs font-medium text-base-content/60 mb-1.5 flex items-center gap-1">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/></svg>
                    Nên làm gì tiếp theo?
                </p>
                <p class="text-xs text-base-content/70">{{ $recommendation }}</p>
            </div>
        </div>
    </div>
</div>

<details class="mb-3" {{ $isSubjectViewer ? '' : 'open' }}>
    <summary class="cursor-pointer text-sm font-semibold text-base-content/70 select-none">
        Lịch sử phiên bản chi tiết (T0 → T{{ max(0, $count - 1) }})
    </summary>

    <div class="mt-3">
        @if($count > 1)
        <label class="flex items-center gap-2 mb-3 cursor-pointer text-xs text-base-content/60">
            <input type="checkbox" id="expert-filter" class="checkbox checkbox-xs">
            Chỉ hiện các phiên bản có sự tham gia của Chuyên gia
        </label>
        @endif

        <div class="relative pl-8">
            @if($snapshots->isNotEmpty())
            <div class="absolute left-[11px] top-2 bottom-2 w-0.5 bg-base-300"></div>
            @endif

            <div class="space-y-5">
                @foreach($snapshots as $snapshot)
                @php
                    $isCurrent = $snapshot->status->value === 'active';
                    $sourceForm = $snapshot->triggerEvent?->sourceAppraisalForm();
                    $sourceEvidence = $snapshot->triggerEvent?->sourceEvidence();
                    $sourceMapping = $snapshot->triggerEvent?->sourceMapping();
                    $hasExpert = $snapshot->inputs->contains(fn ($i) => $i->criterionResult?->form?->assignment?->assessment_method?->value === 'expert');
                @endphp
                <div class="relative timeline-item" data-has-expert="{{ $hasExpert ? '1' : '0' }}" data-snapshot-id="{{ $snapshot->id }}">
                    <span class="absolute -left-8 top-4 w-5 h-5 rounded-full border-4 flex items-center justify-center
                                 {{ $snapshot->has_invalidated_inputs ? 'border-error bg-error' : ($isCurrent ? 'border-primary bg-primary' : 'border-base-300 bg-base-100') }}"></span>

                    <div class="card bg-base-100 shadow-sm border {{ $snapshot->has_invalidated_inputs ? 'border-error' : ($isCurrent ? 'border-primary' : 'border-base-200') }}">
                        <div class="card-body">
                            @if($sourceForm)
                            <p class="text-xs text-base-content/60 mb-2 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5 text-base-content/30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                Trạng thái thay đổi do: <span class="badge badge-xs {{ $sourceForm->assignment->assessment_method->badgeClass() }}">{{ $sourceForm->assignment->assessment_method->label() }}</span>
                                {{ $sourceForm->assignment->assessor->full_name }} vừa nộp phiếu đánh giá
                            </p>
                            @elseif($sourceEvidence)
                            <p class="text-xs text-error mb-2 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                Trạng thái thay đổi do: Minh chứng "{{ $sourceEvidence->title }}" đã bị
                                {{ $sourceEvidence->verification?->verification_status?->value === 'expired' ? 'hết hiệu lực' : 'thu hồi' }} — cần đánh giá lại
                            </p>
                            @elseif($sourceMapping)
                            <p class="text-xs text-error mb-2 flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                Trạng thái thay đổi do: Ánh xạ minh chứng "{{ $sourceMapping->evidence?->title }}" → tiêu chí đã bị bác bỏ
                                sau khi từng được dùng làm căn cứ chấm điểm — cần đánh giá lại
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
                                    <span class="badge {{ $snapshot->levelValue() === 0 ? 'badge-error' : 'badge-neutral' }} badge-lg">{{ $snapshot->levelLabel() }}</span>
                                    @endif
                                    <span class="text-xs text-base-content/50">Điểm: {{ $snapshot->numeric_score ?? '—' }} · Tin cậy: {{ $snapshot->confidence_level ? 'C' . $snapshot->confidence_level : '—' }}</span>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($snapshot->has_invalidated_inputs)
                                    <span class="badge badge-error badge-sm gap-1">⚠️ Rủi ro dữ liệu</span>
                                    @endif
                                    <span class="badge badge-sm {{ $snapshot->status->badgeClass() }}">{{ $snapshot->status->label() }}</span>
                                    @if($canVerifyHash)
                                    <button type="button" class="btn btn-ghost btn-xs verify-hash-btn"
                                            data-url="{{ route('backend.twin.nodes.verify-hash', [$node, $snapshot]) }}">
                                        Verify Hash
                                    </button>
                                    <span class="verify-hash-result text-xs"></span>
                                    @endif
                                </div>
                            </div>

                            <p class="text-xs text-base-content/40 mt-1">
                                Chốt lúc {{ $snapshot->triggerEvent?->processed_at?->format('d/m/Y H:i:s') ?? $snapshot->created_at->format('d/m/Y H:i:s') }} ·
                                Quy tắc {{ $snapshot->scoringRuleVersion->version_number ?? '—' }} ·
                                Hash <code class="text-[10px]">{{ substr($snapshot->snapshot_hash, 0, 16) }}…</code>
                            </p>

                            @if($snapshot->inputs->isNotEmpty())
                            <div class="mt-3 overflow-x-auto">
                                <table class="table table-xs">
                                    <thead>
                                        <tr>
                                            <th>Nguồn</th>
                                            <th>Người chấm</th>
                                            <th class="text-right">Điểm</th>
                                            <th class="text-right">Tin cậy</th>
                                            <th class="text-right">Trọng số</th>
                                            <th class="w-2/5">Minh chứng viện dẫn</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($snapshot->inputs as $input)
                                        @php $result = $input->criterionResult; @endphp
                                        <tr>
                                            <td><span class="badge badge-xs {{ $result?->form?->assignment?->assessment_method?->badgeClass() }}">{{ $result?->form?->assignment?->assessment_method?->label() ?? '—' }}</span></td>
                                            <td class="text-xs">{{ $result?->form?->assignment?->assessor?->full_name ?? '—' }}</td>
                                            <td class="text-xs text-right">
                                                @if($result?->is_insufficient_data)
                                                <span class="text-warning">Chưa đủ DL</span>
                                                @else
                                                {{ $result?->numeric_score }}{{ $result && (float) $result->numeric_score === 0.0 ? ' (chưa đạt L1)' : '' }}
                                                @endif
                                            </td>
                                            <td class="text-xs text-right">{{ $result?->confidence_level ? 'C' . $result->confidence_level : '—' }}</td>
                                            <td class="text-xs text-right">{{ number_format($input->contribution_weight * 100, 0) }}%</td>
                                            <td class="text-xs">
                                                @forelse($result?->resultEvidences ?? [] as $ev)
                                                    @if($ev->mapping?->evidence)
                                                    @php $evidenceModel = $ev->mapping->evidence; @endphp
                                                    <a href="{{ route('backend.evidences.show', $evidenceModel) }}" target="_blank"
                                                       class="flex items-center gap-1 text-primary hover:underline">
                                                        {{ $evidenceModel->evidence_category?->value === 'certificate' ? '📜' : '📎' }}
                                                        {{ $evidenceModel->title }}
                                                    </a>
                                                    @elseif($ev->justification_reason)
                                                    <button type="button" class="flex items-center gap-1 text-base-content/50 hover:text-base-content justification-trigger"
                                                            data-reason="{{ $ev->justification_reason }}">
                                                        👁 <span class="italic">Xem lý do biện luận</span>
                                                    </button>
                                                    @endif
                                                @empty
                                                <span class="text-base-content/30">—</span>
                                                @endforelse
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                </table>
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
    </div>
</details>

<dialog id="justification_modal" class="modal">
    <div class="modal-box max-w-md">
        <h3 class="font-semibold text-base mb-2">Lý do biện luận</h3>
        <p id="justification_modal_text" class="text-sm text-base-content/70 whitespace-pre-line"></p>
        <div class="modal-action">
            <form method="dialog"><button class="btn btn-sm">Đóng</button></form>
        </div>
    </div>
    <form method="dialog" class="modal-backdrop"><button>close</button></form>
</dialog>

<script>
(function () {
    document.querySelectorAll('.justification-trigger').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.getElementById('justification_modal_text').textContent = btn.dataset.reason;
            justification_modal.showModal();
        });
    });

    const filterCheckbox = document.getElementById('expert-filter');
    filterCheckbox?.addEventListener('change', function () {
        document.querySelectorAll('.timeline-item').forEach(function (item) {
            const show = !filterCheckbox.checked || item.dataset.hasExpert === '1';
            item.classList.toggle('hidden', !show);
        });
    });

    document.querySelectorAll('.verify-hash-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const resultSpan = btn.nextElementSibling;
            resultSpan.textContent = 'Đang kiểm tra...';
            fetch(btn.dataset.url, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
            })
                .then((r) => r.json())
                .then((data) => {
                    resultSpan.textContent = data.valid ? '✓ Hash khớp' : '✗ Hash KHÔNG khớp — dữ liệu có thể đã bị can thiệp';
                    resultSpan.className = 'verify-hash-result text-xs ' + (data.valid ? 'text-success' : 'text-error font-semibold');
                })
                .catch(() => {
                    resultSpan.textContent = 'Lỗi kết nối';
                });
        });
    });
})();
</script>

@endsection

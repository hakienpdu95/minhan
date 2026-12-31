@extends('layouts.backend')
@section('title', 'Phiếu đánh giá')

@section('crumb', $form->assignment->subject->full_name)

@section('content')

@php
    $existingByCompetency = $form->criterionResults->keyBy('competency_id');
@endphp

<div class="flex flex-wrap items-center justify-between gap-3 mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Phiếu đánh giá — {{ $form->assignment->subject->full_name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $form->assignment->cycle->name }} ·
            <span class="badge badge-sm {{ $form->assignment->assessment_method->badgeClass() }}">{{ $form->assignment->assessment_method->label() }}</span>
            · <span class="badge badge-sm {{ $form->status->badgeClass() }}">{{ $form->status->label() }}</span>
        </p>
    </div>
    <a href="{{ route('backend.appraisal-forms.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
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

@foreach ($blockedRows as $row)
<div class="alert alert-warning py-2 px-4 mb-4 text-sm flex-wrap justify-between">
    <span>{{ $row === $form->assignment->subject_person_id ? \App\Support\TwinConsent::MISSING : \App\Support\TwinConsent::ROW_MISSING }} Mã dòng: {{ $row }}.</span>
    @if (auth()->user()->can('consent.record') && auth()->user()->current_organization_id === $form->assignment->cycle->organization_id)<a class="btn btn-sm" href="{{ route('backend.paper-consents.create', ['purpose' => \App\Enums\ConsentPurpose::CompetencyTwin->value, 'person' => $row]) }}">Ghi phiếu</a>@endif
</div>
@endforeach
@if ($form->status->value === 'completed' && ! app(\Modules\Appraisal\Services\CompetencyScorer::class)->counts($form))
<div class="alert alert-info py-2 px-4 mb-4 text-sm">Chờ quản lý hoặc chuyên gia chấm. Phiếu tự đánh giá không tự ra cấp độ.</div>
@endif

@php $scoredCount = $checklist->filter(fn($g) => $existingByCompetency->has($g['role_profile_competency']->competency_id))->count(); @endphp
<div class="alert py-2 px-4 mb-5 text-sm bg-base-200 border-base-300">
    Đã chấm {{ $scoredCount }}/{{ $checklist->count() }} {{ $scope ? 'năng lực đã học. Các năng lực khác của vị trí giữ nguyên kết quả cũ.' : 'năng lực bắt buộc.' }}
</div>

@foreach($checklist as $group)
    @php
        $competencyId = $group['role_profile_competency']->competency_id;
        $existing     = $existingByCompetency->get($competencyId);
        $existingEvidenceIds = $existing ? $existing->resultEvidences->pluck('mapping_id')->filter()->all() : [];
        $existingJustification = $existing ? optional($existing->resultEvidences->firstWhere('mapping_id', null))->justification_reason : null;
        $belowFirst = $existing && ! $existing->is_insufficient_data && $existing->proficiency_level_id === null;
        $firstLevel = $group['criteria']->first(fn ($item) => $item['level']->level_value == 1);
        $canScore = auth()->user()->can('score', $form) && $form->status->isEditable();
    @endphp
    <details class="appraisal-competency-block card bg-base-100 shadow-sm border border-base-200 mb-4" {{ $existing ? '' : 'open' }}>
        <summary class="card-body py-3 cursor-pointer flex-row items-center justify-between gap-3">
            <div>
                <span class="font-semibold">{{ $group['role_profile_competency']->competency->name ?? $group['role_profile_competency']->competency_label }}</span>
                <span class="text-xs text-base-content/50 ml-2">Mục tiêu: L{{ $group['role_profile_competency']->target_level }}{{ $group['role_profile_competency']->is_mandatory ? ' · Bắt buộc' : '' }}</span>
            </div>
            @if($existing)
                @if($existing->is_insufficient_data)
                <span class="badge badge-sm badge-warning">Chưa đủ dữ liệu</span>
                @elseif($existing->proficiency_level_id === null)
                <span class="badge badge-sm badge-error">Chưa đạt L1 · C{{ $existing->confidence_level }}</span>
                @else
                <span class="badge badge-sm badge-success">{{ $existing->proficiencyLevel->level_code }} · C{{ $existing->confidence_level }}</span>
                @endif
            @else
                <span class="badge badge-sm badge-ghost">Chưa chấm</span>
            @endif
        </summary>

        <div class="card-body pt-0">
            <form method="POST" action="{{ route('backend.appraisal-forms.criterion-results.store', $form) }}" class="space-y-4">
                @csrf

                <div class="level-group">
                    <p class="text-xs font-medium text-base-content/60 mb-2">Mức năng lực đạt được</p>
                    <div class="flex flex-wrap gap-2">
                        @if($firstLevel)
                        <label class="level-option cursor-pointer relative" data-description="Đã có căn cứ để chấm và người này chưa đạt cấp thấp nhất. Chưa có căn cứ thì dùng ô &quot;Chưa đủ dữ liệu&quot;.">
                            <input type="radio" name="criterion_id" value="below:{{ $firstLevel['criterion']->id }}" class="level-radio hidden peer" {{ $belowFirst ? 'checked' : '' }} {{ !$canScore ? 'disabled' : '' }} required>
                            <div class="w-20 h-16 flex items-center justify-center text-center rounded-lg border-2 border-base-300 text-xs font-bold text-base-content/60
                                        peer-checked:border-error peer-checked:bg-error peer-checked:text-error-content hover:border-error/50 transition select-none">Chưa đạt L1</div>
                        </label>
                        @endif
                        @foreach($group['criteria'] as $item)
                        @php $isTarget = $item['level']->level_value == $group['role_profile_competency']->target_level; @endphp
                        <label class="level-option cursor-pointer relative"
                               data-description="{{ $item['level']->general_behavior }}"
                               data-autonomy="{{ $item['level']->autonomy_responsibility }}"
                               data-criterion="{{ $item['criterion']->description }}">
                            <input type="radio" name="criterion_id" value="{{ $item['criterion']->id }}" class="level-radio hidden peer"
                                   {{ ! $belowFirst && $existing?->criterion_id === $item['criterion']->id ? 'checked' : '' }} {{ !$canScore ? 'disabled' : '' }} required>
                            <div class="w-16 h-16 flex flex-col items-center justify-center rounded-lg border-2 border-base-300 text-sm font-bold text-base-content/60
                                        peer-checked:border-primary peer-checked:bg-primary peer-checked:text-primary-content
                                        hover:border-primary/50 transition select-none">
                                {{ $item['level']->level_code }}
                            </div>
                            @if($isTarget)
                            <span class="absolute -top-2 -right-2 text-sm" title="Mức mục tiêu của vị trí này">🎯</span>
                            @endif
                        </label>
                        @endforeach
                    </div>
                    @if($group['criteria']->isEmpty())
                    <p class="text-xs text-base-content/40 italic">Chưa có tiêu chí nào được cấu hình cho năng lực này ở Khung năng lực.</p>
                    @else
                    <div class="level-description mt-2 text-xs rounded-lg p-2.5 bg-base-200 text-base-content/60 transition-colors">
                        Di chuột hoặc chọn 1 mức để xem mô tả hành vi tương ứng.
                    </div>
                    @endif
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="confidence-group">
                        <p class="text-xs font-medium text-base-content/60 mb-2 flex items-center gap-1">
                            Mức độ tin cậy
                            <span class="tooltip tooltip-right" data-tip="Mức độ tự tin của bạn về điểm số này, dựa trên số lượng và chất lượng minh chứng đang có.">
                                <span class="inline-flex items-center justify-center w-3.5 h-3.5 rounded-full border border-base-content/40 text-base-content/50 text-[9px] font-bold cursor-help">i</span>
                            </span>
                        </p>
                        <div class="flex flex-wrap gap-3">
                            @foreach([
                                1 => ['C1', 'Thấp', 'Dựa trên cảm tính/quan sát gián tiếp'],
                                2 => ['C2', 'Trung bình', 'Có minh chứng nhưng chưa đầy đủ'],
                                3 => ['C3', 'Cao', 'Minh chứng rõ ràng, đầy đủ, đã xác thực'],
                            ] as $value => $label)
                            <label class="cursor-pointer">
                                <input type="radio" name="confidence_level" value="{{ $value }}" class="confidence-radio hidden peer"
                                       {{ $existing?->confidence_level == $value ? 'checked' : '' }} {{ !$canScore ? 'disabled' : '' }} required>
                                <div class="w-24 flex flex-col items-center justify-center rounded-lg border-2 border-base-300 py-1.5 px-1
                                            peer-checked:border-secondary peer-checked:bg-secondary/10
                                            hover:border-secondary/50 transition select-none text-center">
                                    <span class="text-xs font-semibold text-base-content/70">{{ $label[0] }} — {{ $label[1] }}</span>
                                    <span class="text-[10px] text-base-content/45 leading-tight mt-0.5">{{ $label[2] }}</span>
                                </div>
                            </label>
                            @endforeach
                        </div>
                    </div>

                    <label class="flex items-center gap-2 cursor-pointer self-end pb-1">
                        <input type="checkbox" name="is_insufficient_data" value="1" class="insufficient-toggle checkbox checkbox-sm"
                               {{ $existing?->is_insufficient_data ? 'checked' : '' }} {{ !$canScore ? 'disabled' : '' }}>
                        <span class="text-xs">Chưa đủ dữ liệu để chấm năng lực này</span>
                    </label>
                </div>

                <div class="evidence-group bg-base-200/60 rounded-lg p-3">
                    <p class="text-xs font-medium text-base-content/60 mb-2">Minh chứng đã xác nhận của {{ $form->assignment->subject->full_name }}</p>
                    @if($group['competency_mappings']->isEmpty())
                    <p class="text-xs text-base-content/40 italic">Chưa có minh chứng nào được xác nhận cho năng lực này — bắt buộc ghi lý do bên dưới.</p>
                    @else
                    <div class="space-y-1.5">
                        @foreach($group['competency_mappings'] as $mapping)
                        <label class="flex items-center gap-2 cursor-pointer bg-base-100 rounded-md px-2.5 py-1.5 border border-base-200">
                            <input type="checkbox" name="mapping_ids[]" value="{{ $mapping->id }}" class="mapping-checkbox checkbox checkbox-xs"
                                   {{ in_array($mapping->id, $existingEvidenceIds, true) ? 'checked' : '' }} {{ !$canScore ? 'disabled' : '' }}>
                            <span class="text-xs">{{ $mapping->evidence->title }}</span>
                            <span class="badge badge-xs badge-ghost">{{ $mapping->criterion->proficiencyLevel->level_code ?? '' }}</span>
                        </label>
                        @endforeach
                    </div>
                    @endif
                </div>

                @if($group['suggestions']->isNotEmpty())
                <details class="text-xs">
                    <summary class="cursor-pointer font-medium text-base-content/70">Gợi ý minh chứng nên có</summary>
                    <p class="mt-1 text-base-content/70">Không phải danh sách bắt buộc. Loại khác vẫn được nếu người xác minh chấp nhận.</p>
                    <dl class="mt-2 space-y-2">
                        @foreach($group['suggestions'] as $level => $rules)
                        <div><dt class="font-medium">{{ $level }}</dt>
                            <dd><ul class="list-disc list-inside">@foreach($rules as $rule)<li>{{ $rule->evidence_type->label() }}: {{ $rule->description }} ({{ $rule->validityLabel() }})</li>@endforeach</ul></dd></div>
                        @endforeach
                    </dl>
                </details>
                @endif

                <div>
                    <p class="justification-label text-xs font-medium text-base-content/60 mb-1.5">Lý do <span class="required-mark hidden text-error">* bắt buộc vì chưa chọn minh chứng</span></p>
                    <textarea name="justification_reason" rows="2" class="justification-textarea textarea textarea-bordered textarea-sm w-full" {{ !$canScore ? 'disabled' : '' }}
                              placeholder="VD: quan sát trực tiếp trong quá trình làm việc...">{{ $existingJustification }}</textarea>
                </div>

                <input type="text" name="assessor_notes" placeholder="Ghi chú thêm (tùy chọn)" value="{{ $existing?->assessor_notes }}"
                       class="input input-bordered input-sm w-full" {{ !$canScore ? 'disabled' : '' }}>

                @if($canScore)
                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary btn-sm">Lưu năng lực này</button>
                </div>
                @endif
            </form>
        </div>
    </details>
@endforeach

@can('score', $form)
<div class="flex justify-end gap-2">
    @if($form->status->isEditable())
    <form method="POST" action="{{ route('backend.appraisal-forms.submit', $form) }}">
        @csrf
        <button type="submit" class="btn btn-primary btn-sm">Nộp phiếu</button>
    </form>
    @endif
</div>
@endcan

@can('manage', $form)
<div class="flex justify-end gap-2 mt-3">
    @if($form->status->value === 'submitted')
    <form method="POST" action="{{ route('backend.appraisal-forms.complete', $form) }}">
        @csrf
        <button type="submit" class="btn btn-success btn-sm">Chốt phiếu</button>
    </form>
    @endif
    @if($form->status->value !== 'voided')
    <form method="POST" action="{{ route('backend.appraisal-forms.void', $form) }}">
        @csrf
        <button type="submit" class="btn btn-error btn-outline btn-sm">Hủy phiếu</button>
    </form>
    @endif
</div>
@endcan

<script>
(function () {
    function updateJustificationCue(block) {
        const textarea = block.querySelector('.justification-textarea');
        if (!textarea) return;

        const insufficient = block.querySelector('.insufficient-toggle')?.checked ?? false;
        const anyEvidenceChecked = block.querySelectorAll('.mapping-checkbox:checked').length > 0;
        const requiredMark = block.querySelector('.required-mark');
        const needsJustification = !insufficient && !anyEvidenceChecked;

        textarea.required = needsJustification;
        textarea.classList.toggle('textarea-error', needsJustification);
        requiredMark?.classList.toggle('hidden', !needsJustification);
    }

    function toggleInsufficient(block) {
        const checked = block.querySelector('.insufficient-toggle')?.checked ?? false;

        block.querySelector('.level-group')?.classList.toggle('opacity-40', checked);
        block.querySelector('.confidence-group')?.classList.toggle('opacity-40', checked);
        block.querySelector('.evidence-group')?.classList.toggle('opacity-40', checked);
        block.querySelector('.evidence-group')?.classList.toggle('pointer-events-none', checked);

        if (checked) {
            const level = block.querySelector('.level-radio:checked') || block.querySelector('.level-radio:not(:disabled):not([value^="below:"])');
            const confidence = block.querySelector('.confidence-radio:checked') || block.querySelector('.confidence-radio:not(:disabled)');
            if (level) level.checked = true;
            if (confidence) confidence.checked = true;
        }

        updateJustificationCue(block);
        updateLevelDescription(block);
    }

    function renderLevelDescription(panel, option) {
        if (!option) {
            panel.classList.remove('bg-primary/10');
            panel.classList.add('bg-base-200');
            panel.textContent = 'Di chuột hoặc chọn 1 mức để xem mô tả hành vi tương ứng.';
            return;
        }

        const parts = [];
        if (option.dataset.description) parts.push(option.dataset.description);
        if (option.dataset.criterion) parts.push('Tiêu chí: ' + option.dataset.criterion);
        if (option.dataset.autonomy) parts.push('Mức tự chủ: ' + option.dataset.autonomy);
        panel.textContent = parts.join(' — ');
    }

    function checkedLevelOption(block) {
        const checked = block.querySelector('.level-radio:checked');
        return checked ? checked.closest('.level-option') : null;
    }

    function updateLevelDescription(block, previewOption) {
        const panel = block.querySelector('.level-description');
        if (!panel) return;

        const option = previewOption || checkedLevelOption(block);
        const isPreview = !!previewOption && previewOption !== checkedLevelOption(block);
        panel.classList.toggle('bg-primary/10', !!option && !isPreview);
        panel.classList.toggle('bg-base-200', !option || isPreview);
        renderLevelDescription(panel, option);
    }

    document.querySelectorAll('.appraisal-competency-block').forEach(function (block) {
        toggleInsufficient(block);

        block.querySelectorAll('.level-option').forEach(function (option) {
            option.addEventListener('mouseenter', function () { updateLevelDescription(block, option); });
            option.addEventListener('mouseleave', function () { updateLevelDescription(block); });
        });
    });

    document.addEventListener('change', function (e) {
        const block = e.target.closest('.appraisal-competency-block');
        if (!block) return;

        if (e.target.matches('.insufficient-toggle')) {
            toggleInsufficient(block);
        } else if (e.target.matches('.mapping-checkbox')) {
            updateJustificationCue(block);
        } else if (e.target.matches('.level-radio')) {
            updateLevelDescription(block);
        }
    });
})();
</script>

@endsection

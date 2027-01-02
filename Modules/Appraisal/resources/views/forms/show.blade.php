@extends('layouts.backend')
@section('title', 'Phiếu chấm, ' . $form->assignment->subject->full_name)

@section('crumb', $form->assignment->subject->full_name)

@section('content')
@php
    use App\Support\TwinConsent;
    use Modules\Appraisal\Enums\AppraisalFormStatus as Status;
    use Modules\Twin\Support\TwinOverview;

    $task     = $form->assignment;
    $subject  = $task->subject->full_name;
    $self     = $task->isSelfAssessment();
    $canScore = auth()->user()->can('score', $form) && $form->status->isEditable();
    $canManage = auth()->user()->can('manage', $form);
    $results  = $form->criterionResults->keyBy('competency_id');
    // Mở sẵn năng lực đang báo lỗi, không có thì năng lực chưa chấm đầu tiên.
    $opened   = old('competency') ?? $checklist->pluck('role_profile_competency.competency_id')->first(fn ($id) => ! $results->has($id));
    $trust    = [1 => ['Thấp', 'Quan sát gián tiếp, chưa có minh chứng'], 2 => ['Trung bình', 'Có minh chứng nhưng chưa đầy đủ'], 3 => ['Cao', 'Minh chứng rõ, đã xác minh']];
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Phiếu chấm năng lực: {{ $subject }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $task->roleProfile->positionName() }} · {{ $task->cycle->name }}</p>
    </div>
    @can('view', $task->cycle)
    @if ($task->hasConsent())
    <a href="{{ route('backend.appraisal-cycles.subjects.show', [$task->cycle, $task->subject_person_id]) }}" class="btn btn-ghost btn-sm">Các phiếu của {{ $subject }}</a>
    @else
    <a href="{{ route('backend.appraisal-cycles.edit', $task->cycle) }}" class="btn btn-ghost btn-sm">Về đợt đánh giá</a>
    @endif
    @else
    <a href="{{ route('backend.appraisal-forms.index') }}" class="btn btn-ghost btn-sm">Về phiếu của tôi</a>
    @endcan
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())
<div class="alert alert-error py-2 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
@foreach ($blockedRows as $row)
<div class="alert alert-warning py-2 px-4 mb-4 text-sm flex-wrap justify-between">
    <span>{{ $row === $task->subject_person_id ? TwinConsent::MISSING : TwinConsent::ROW_MISSING }} Mã dòng: {{ $row }}.</span>
    @if (auth()->user()->can('consent.record') && auth()->user()->current_organization_id === $task->cycle->organization_id)<a class="btn btn-sm" href="{{ route('backend.paper-consents.create', ['purpose' => \App\Enums\ConsentPurpose::CompetencyTwin->value, 'person' => $row]) }}">Ghi phiếu</a>@endif
</div>
@endforeach

<section class="card bg-base-100 border border-base-200 border-l-4 {{ ['success' => 'border-l-success', 'warning' => 'border-l-warning', 'error' => 'border-l-error', 'info' => 'border-l-info'][$standing->tone] }} p-5 mb-4" aria-label="Tình trạng phiếu">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="max-w-2xl">
            <p class="text-lg font-semibold">{{ $standing->headline }}</p>
            @if ($standing->next)<p class="text-sm mt-1"><strong>Việc tiếp theo:</strong> {{ $standing->next }}</p>@endif
            @if ($scope)<p class="text-sm mt-1">Đánh giá lại sau đào tạo: đã chấm {{ $standing->scored }}/{{ $standing->required }} năng lực đã học. Các năng lực khác của vị trí giữ nguyên kết quả cũ.</p>@endif
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($canScore && $standing->readyToSubmit)
            <form method="POST" action="{{ route('backend.appraisal-forms.submit', $form) }}" onsubmit="return confirm('Nộp phiếu? Nộp rồi thì không sửa được điểm.')">@csrf<button class="btn btn-primary btn-sm">Nộp phiếu</button></form>
            @endif
            @if ($canManage && $form->status === Status::Submitted)
            <form method="POST" action="{{ route('backend.appraisal-forms.complete', $form) }}">@csrf<button class="btn btn-primary btn-sm">Chốt phiếu</button></form>
            @endif
            @if ($canManage && $form->status !== Status::Voided)
            <form method="POST" action="{{ route('backend.appraisal-forms.void', $form) }}" onsubmit="return confirm('{{ $form->status === Status::Completed ? 'Hủy phiếu đã chốt? Bản sao số sẽ tính lại, không còn dựa vào phiếu này.' : 'Hủy phiếu này?' }}')">@csrf<button class="btn btn-ghost btn-sm text-error">Hủy phiếu</button></form>
            @endif
        </div>
    </div>
    <x-work-steps :steps="$standing->steps()" label="Các bước của phiếu" />
    <dl class="grid grid-cols-1 sm:grid-cols-3 gap-x-6 gap-y-3 mt-4 pt-4 border-t border-base-200 text-sm">
        <div><dt class="text-base-content/70">Người chấm</dt><dd class="font-semibold">{{ $self ? "{$subject} tự chấm" : $task->assessor->full_name }}</dd></div>
        <div><dt class="text-base-content/70">Nguồn chấm</dt><dd class="font-semibold">{{ $task->assessment_method->label() }}</dd><dd class="text-xs text-base-content/70">{{ $task->assessment_method->hint() }}</dd></div>
        <div><dt class="text-base-content/70">Ảnh hưởng tới kết quả</dt><dd class="font-semibold">{{ $standing->effect() }}</dd></div>
    </dl>
</section>

@foreach ($checklist as $group)
@php
    $need      = $group['role_profile_competency'];
    $id        = $need->competency_id;
    $name      = $need->competency->name ?? $need->competency_label;
    $result    = $results->get($id);
    $retry     = old('competency') === $id; // vừa gửi mà bị trả lại: giữ những gì đã nhập
    $first     = $group['criteria']->first();
    $firstLevel = $group['criteria']->first(fn ($item) => $item['level']->level_value == 1);
    $goal      = $group['criteria']->first(fn ($item) => $item['level']->level_value == $need->target_level);
    $level     = $result === null ? null : ($result->is_insufficient_data ? null : (int) $result->numeric_score);
    $label     = $result === null ? 'Chưa chấm' : ($result->is_insufficient_data ? 'Chưa đủ căn cứ' : 'Chấm ' . TwinOverview::levelLabel($level));
    $tone      = match (true) { $result === null => 'badge-ghost', $level === null => 'badge-neutral', $level >= $need->target_level => 'badge-success', default => 'badge-warning' };
    $cited     = $result?->resultEvidences->pluck('mapping')->filter() ?? collect();
    $reason    = $result?->resultEvidences->firstWhere('mapping_id', null)?->justification_reason;
    $choice    = $retry ? old('criterion_id') : match (true) {
        $result === null              => null,
        $result->is_insufficient_data => "insufficient:{$first['criterion']->id}",
        $level === 0                  => "below:{$firstLevel['criterion']->id}",
        default                       => $result->criterion_id,
    };
    $node      = $nodes->get($id);
@endphp
<details id="nang-luc-{{ $id }}" class="card bg-base-100 border border-base-200 mb-3 scroll-mt-24" @if ($canScore ? $opened === $id : $result !== null) open @endif>
    <summary class="p-5 cursor-pointer">
        <span class="font-semibold">{{ $loop->iteration }}. {{ $name }}</span>
        <span class="badge badge-sm {{ $tone }} ml-1">{{ $label }}</span>
        <span class="text-sm text-base-content/70 ml-1">Vị trí cần {{ TwinOverview::levelLabel($need->target_level) }}{{ $need->is_mandatory ? '' : ', không bắt buộc' }}</span>
    </summary>

    @if (! $canScore)
    <div class="px-5 pb-5 grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
        @if ($result === null)
        <p>{{ $form->status === Status::Draft ? 'Người chấm chưa chấm năng lực này.' : 'Phiếu không chấm năng lực này.' }}</p>
        @else
        <div>
            <h3 class="font-semibold">{{ $level === null ? 'Chưa kết luận được cấp' : ($level === 0 ? 'Chưa đạt cấp nào' : TwinOverview::levelLabel($level) . ': làm được gì') }}</h3>
            @if ($level)<x-criterion-text :text="$group['criteria']->firstWhere('criterion.id', $result->criterion_id)['criterion']->description ?? ''" class="mt-1" />
            @elseif ($level === null)<p class="mt-1">Người chấm xem rồi nhưng chưa đủ căn cứ để xếp cấp. Cần thêm minh chứng.</p>
            @else<p class="mt-1">Đã có căn cứ để chấm và người này chưa làm được cấp thấp nhất.</p>@endif
            @if ($goal && $level !== null && $level < $need->target_level)
            <h3 class="font-semibold mt-3">Vị trí cần {{ TwinOverview::levelLabel($need->target_level) }}</h3>
            <x-criterion-text :text="$goal['criterion']->description" class="mt-1" />
            @endif
        </div>
        <div>
            <h3 class="font-semibold">Căn cứ chấm</h3>
            @if ($cited->isNotEmpty())
            <ul class="mt-1 list-disc pl-5">@foreach ($cited as $mapping)<li>@if ($mapping->evidence && auth()->user()->can('view', $mapping->evidence))<a href="{{ route('backend.evidences.show', $mapping->evidence) }}" class="link">{{ $mapping->evidence->title }}</a>@else{{ $mapping->evidence?->title ?? 'Minh chứng đã xóa' }}@endif</li>@endforeach</ul>
            @elseif ($reason)
            <p class="mt-1">{{ $reason }} <span class="text-base-content/70">(không kèm minh chứng)</span></p>
            @else
            <p class="mt-1">Không có.</p>
            @endif
            @if ($level !== null)<p class="mt-2"><strong>Độ tin cậy:</strong> {{ $trust[$result->confidence_level][0] ?? 'Chưa có' }}</p>@endif
            @if ($result->assessor_notes)<p class="mt-2"><strong>Nhận xét:</strong> {{ $result->assessor_notes }}</p>@endif
            @if ($node && $form->status === Status::Completed)<p class="mt-2"><strong>Kết quả chung hiện tại:</strong> {{ $node->currentSnapshot->levelLabel() }}. <a href="{{ route('backend.twin.nodes.show', $node) }}" class="link">Xem Bản sao số</a></p>@endif
        </div>
        @endif
    </div>
    @elseif ($group['criteria']->isEmpty())
    <p class="px-5 pb-5 text-sm">Khung năng lực chưa có tiêu chí cho năng lực này nên chưa chấm được.</p>
    @else
    <form method="POST" action="{{ route('backend.appraisal-forms.criterion-results.store', $form) }}" class="px-5 pb-5 space-y-5 text-sm"
          x-data="{ level: {{ Js::from($choice ?? '') }}, cited: {{ Js::from($retry ? (array) old('mapping_ids') : $cited->pluck('id')->values()) }}, get unclear() { return this.level.startsWith('insufficient:') } }">
        @csrf
        <input type="hidden" name="competency" value="{{ $id }}">
        <fieldset>
            <legend class="font-semibold mb-2">1. {{ $self ? 'Bạn' : $subject }} đang làm được tới mức nào?</legend>
            <div class="space-y-2">
                @if ($firstLevel)
                <label class="flex gap-3 border border-base-200 rounded-lg p-3 cursor-pointer has-checked:border-primary has-checked:bg-primary/5">
                    <input type="radio" name="criterion_id" value="below:{{ $firstLevel['criterion']->id }}" x-model="level" required class="radio radio-sm mt-0.5">
                    <span><strong>Chưa đạt cấp nào.</strong> Đã có căn cứ để chấm và chưa làm được cấp thấp nhất.</span>
                </label>
                @endif
                @foreach ($group['criteria'] as $item)
                @php $isGoal = $item['level']->level_value == $need->target_level; @endphp
                <label class="flex gap-3 border border-base-200 rounded-lg p-3 cursor-pointer has-checked:border-primary has-checked:bg-primary/5">
                    <input type="radio" name="criterion_id" value="{{ $item['criterion']->id }}" x-model="level" required class="radio radio-sm mt-0.5">
                    <span><strong>{{ $item['level']->label() }}</strong>@if ($isGoal) <span class="badge badge-sm badge-primary badge-outline">Vị trí cần mức này</span>@endif
                        <x-criterion-text :text="$item['criterion']->description" />
                        @if ($item['level']->autonomy_responsibility)<span class="block text-base-content/70 mt-1">Mức tự chủ: {{ $item['level']->autonomy_responsibility }}</span>@endif
                    </span>
                </label>
                @endforeach
                <label class="flex gap-3 border border-base-200 rounded-lg p-3 cursor-pointer has-checked:border-primary has-checked:bg-primary/5">
                    <input type="radio" name="criterion_id" value="insufficient:{{ $first['criterion']->id }}" x-model="level" required class="radio radio-sm mt-0.5">
                    <span><strong>Chưa đủ căn cứ để chấm.</strong> Không tính là chưa đạt, chỉ báo cần thêm minh chứng.</span>
                </label>
            </div>
        </fieldset>

        <fieldset x-show="! unclear" x-bind:disabled="unclear">
            <legend class="font-semibold mb-2">2. Dựa vào đâu?</legend>
            @if ($group['competency_mappings']->isEmpty())
            <p>{{ $self ? 'Bạn' : $subject }} chưa có minh chứng nào đã xác minh cho năng lực này. Ghi căn cứ khác bên dưới{{ $maySubmitEvidence ? ', hoặc nộp minh chứng trước rồi quay lại chấm' : '' }}.
                @if ($maySubmitEvidence)<a href="{{ route('backend.evidences.create', array_filter(['person_id' => $self ? null : $task->subject->canonical()->id, 'criterion_id' => ($goal ?? $first)['criterion']->id])) }}" class="link">Nộp minh chứng</a>@endif</p>
            @else
            <p class="text-base-content/70 mb-2">Minh chứng đã xác minh cho năng lực này. Chọn những minh chứng bạn dùng để chấm.</p>
            <div class="space-y-2">
                @foreach ($group['competency_mappings'] as $mapping)
                <div class="flex gap-3 border border-base-200 rounded-lg p-3">
                    <input id="map-{{ $mapping->id }}" type="checkbox" name="mapping_ids[]" value="{{ $mapping->id }}" x-model="cited" class="checkbox checkbox-sm mt-0.5">
                    <div><label for="map-{{ $mapping->id }}" class="font-semibold cursor-pointer">{{ $mapping->evidence->title }}</label> <span class="text-base-content/70">cho cấp {{ $mapping->criterion->proficiencyLevel->label() }}</span>
                        @if ($mapping->evidence->description)<p>{{ Str::limit($mapping->evidence->description, 200) }}</p>@endif
                        @can('view', $mapping->evidence)<a href="{{ route('backend.evidences.show', $mapping->evidence) }}" target="_blank" class="link text-xs">Xem minh chứng (mở tab mới)</a>@endcan</div>
                </div>
                @endforeach
            </div>
            @endif
            <div class="mt-3" x-show="! cited.length">
                <label for="reason-{{ $id }}" class="block font-semibold mb-1">Căn cứ khác <span class="font-normal text-base-content/70">(bắt buộc khi không chọn minh chứng)</span></label>
                <textarea id="reason-{{ $id }}" name="justification_reason" rows="2" x-bind:required="! cited.length && ! unclear" x-bind:disabled="cited.length > 0" class="textarea textarea-bordered textarea-sm w-full" placeholder="VD: quan sát trực tiếp khi nhận hàng tháng 12, tự xử lý được chênh lệch số liệu">{{ $retry ? old('justification_reason') : $reason }}</textarea>
            </div>
            @if ($group['suggestions']->isNotEmpty())
            <details class="mt-3">
                <summary class="cursor-pointer w-fit link">Gợi ý minh chứng nên có</summary>
                <p class="mt-1 text-base-content/70">Không phải danh sách bắt buộc. Loại khác vẫn được nếu người xác minh chấp nhận.</p>
                <dl class="mt-2 space-y-2">
                    @foreach ($group['suggestions'] as $code => $rules)
                    <div><dt class="font-semibold">{{ $code }}</dt><dd><ul class="list-disc pl-5">@foreach ($rules as $rule)<li>{{ $rule->evidence_type->label() }}: {{ $rule->description }} ({{ $rule->validityLabel() }})</li>@endforeach</ul></dd></div>
                    @endforeach
                </dl>
            </details>
            @endif
        </fieldset>

        <fieldset x-show="! unclear" x-bind:disabled="unclear">
            <legend class="font-semibold mb-2">3. Bạn chắc chắn tới đâu?</legend>
            <div class="grid sm:grid-cols-3 gap-2">
                @foreach ($trust as $value => [$title, $hint])
                <label class="flex gap-3 border border-base-200 rounded-lg p-3 cursor-pointer has-checked:border-primary has-checked:bg-primary/5">
                    <input type="radio" name="confidence_level" value="{{ $value }}" required class="radio radio-sm mt-0.5" @checked(($retry ? old('confidence_level') : ($result?->is_insufficient_data ? null : $result?->confidence_level)) == $value)>
                    <span><strong>{{ $title }}</strong><span class="block text-base-content/70">{{ $hint }}</span></span>
                </label>
                @endforeach
            </div>
        </fieldset>

        <div>
            <label for="note-{{ $id }}" class="block font-semibold mb-1">Nhận xét <span class="font-normal text-base-content/70">(không bắt buộc)</span></label>
            <textarea id="note-{{ $id }}" name="assessor_notes" rows="2" class="textarea textarea-bordered textarea-sm w-full" placeholder="Cần làm thêm gì để lên mức tiếp theo">{{ $retry ? old('assessor_notes') : $result?->assessor_notes }}</textarea>
        </div>
        <div class="flex justify-end"><button class="btn btn-primary btn-sm">{{ $result ? 'Lưu thay đổi' : 'Lưu và chấm tiếp' }}</button></div>
    </form>
    @endif
</details>
@endforeach
@endsection

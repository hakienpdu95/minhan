@extends('layouts.backend')
@section('title', $person->name . ', ' . $cycle->name)
@section('crumb', $person->name)

@section('content')
@php
    use Modules\Appraisal\Enums\AppraisalFormStatus as Status;
    use Modules\Appraisal\Support\CyclePeople;
    use Modules\Twin\Support\TwinOverview;

    $twin    = $person->result?->items->keyBy('competencyId') ?? collect();
    $tone    = ['waiting' => 'border-l-warning', 'overdue' => 'border-l-error', 'gap' => 'border-l-warning', 'met' => 'border-l-success'][$person->group] ?? 'border-l-info';
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mt-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $person->name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $person->position ?? 'Chưa có hồ sơ vị trí' }} · <a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="link">{{ $cycle->name }}</a></p>
    </div>
    @if ($next)<a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $next->id]) }}" class="btn btn-sm">Người tiếp theo: {{ $next->name }}</a>@endif
</div>

@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>@endif
@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif

<section class="card bg-base-100 border border-base-200 border-l-4 {{ $tone }} p-5 mb-4" aria-label="Tình trạng">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-lg font-semibold">{{ CyclePeople::standing($person) }}</p>
        <div class="flex flex-wrap gap-2">
            @if ($person->result && $resultsUrl)<a href="{{ route('backend.twin.nodes.show', $person->result->firstNodeId) }}" class="btn btn-sm">Bản sao số</a>@endif
            @if ($person->group === 'gap' && $summaryUrl)<a href="{{ $summaryUrl }}" class="btn btn-primary btn-sm">Tổng hợp khoảng cách</a>@endif
        </div>
    </div>
    <div class="text-sm mt-3">@include('appraisal::cycles._tasks', ['inline' => true])</div>
</section>

@if ($rows->isNotEmpty() && $missing->isNotEmpty())
<p class="alert alert-warning py-2 px-4 mb-4 text-sm">Năng lực bắt buộc chưa được chấm: {{ $missing->join(', ') }}.</p>
@endif

@foreach ($rows as $row)
@php
    $need   = $row['need'];
    $level  = $row['level'];
    $now    = $twin->get($row['competency']?->id);
    // Chưa chốt thì đối chiếu tiêu chí của mức người chấm vừa cho, để quyết định chốt hay không.
    $given  = $row['pending'] ? $row['sources']->where('is_insufficient_data', false)->last()?->numeric_score : $level;
    $does   = $given ? $row['levels']->get((int) $given)?->criteria->first() : null;
    $goal   = $need && $given !== null && $given < $need->target_level ? $row['levels']->get($need->target_level)?->criteria->first() : null;
    $scored = ! $row['pending'] && ! $row['awaiting'];
@endphp
<section class="card bg-base-100 border border-base-200 p-5 mb-3" aria-label="{{ $row['competency']?->name }}">
    <div class="flex flex-wrap items-start justify-between gap-x-6 gap-y-2">
        <div>
            <h2 class="font-semibold">{{ $row['competency']->name ?? 'Không rõ' }}</h2>
            <p class="text-sm text-base-content/70">{{ $need ? 'Vị trí cần ' . TwinOverview::levelLabel($need->target_level) . ($need->is_mandatory ? '' : ', không bắt buộc') : 'Vị trí không yêu cầu' }}</p>
        </div>
        <div class="text-right max-sm:text-left">
            @if ($scored)
            <p><strong>{{ TwinOverview::levelLabel($level) }}</strong>
                @if ($row['category'])<span class="badge badge-sm whitespace-nowrap ml-1 {{ $need->is_mandatory ? $row['category']->badgeClass() : 'badge-ghost' }}" title="{{ $row['category']->hint() }}">{{ $row['category']->label() }}</span>@endif</p>
            <p class="text-xs text-base-content/70">{{ collect([
                $row['final_score'] !== null && $row['final_score'] != $level ? 'Điểm ' . rtrim(rtrim(number_format($row['final_score'], 2, ',', ''), '0'), ',') . ', lấy cấp dưới' : null,
                $now && $now->nodeId && $now->label !== TwinOverview::levelLabel($level) ? "Bản sao số nay là {$now->label}" : ($now?->previous ? "Lần trước {$now->previous}" : null),
            ])->filter()->join(' · ') }}</p>
            @else
            <span class="badge badge-sm {{ $row['pending'] ? 'badge-warning' : 'badge-ghost' }}">{{ $row['pending'] ? 'Chờ chốt phiếu' : 'Chờ quản lý hoặc chuyên gia chấm' }}</span>
            @endif
        </div>
    </div>

    <ul class="mt-3 border-t border-base-200 divide-y divide-base-200 text-sm">
        @foreach ($row['sources'] as $source)
        @php
            $task    = $source->form->assignment;
            $used    = $source->resultEvidences->pluck('mapping.evidence')->filter();
            $reasons = $source->resultEvidences->whereNull('mapping_id')->pluck('justification_reason')->filter();
        @endphp
        <li class="py-2.5 grid gap-x-6 gap-y-1 sm:grid-cols-[14rem_10rem_minmax(0,1fr)]">
            <span>{{ $task->assessment_method->label() }}@unless ($task->isSelfAssessment())<span class="block text-xs text-base-content/70">{{ $task->assessor->full_name }}</span>@endunless</span>
            <span><span class="font-semibold">{{ $source->is_insufficient_data ? 'Chưa đủ căn cứ' : TwinOverview::levelLabel((int) $source->numeric_score) }}</span>
                <span class="block text-xs text-base-content/70">{{ $source->form->status === Status::Submitted ? 'Chưa chốt' : ($source->is_insufficient_data ? '' : 'Tin cậy ' . Str::lower(TwinOverview::confidenceLabel($source->confidence_level))) }}</span></span>
            <div class="min-w-0 wrap-anywhere">
                @foreach ($used as $evidence)
                <p>Minh chứng: @can('view', $evidence)<a href="{{ route('backend.evidences.show', $evidence) }}" class="link">{{ $evidence->title }}</a>@else{{ $evidence->title }}@endcan
                    @unless ($evidence->isUsableForScoring())<span class="badge badge-sm badge-error">{{ $evidence->verification?->verification_status->label() ?? 'Chưa xác minh' }}</span>@endunless</p>
                @endforeach
                @foreach ($reasons as $reason)<p>{{ $reason }} <span class="text-base-content/70">(không kèm minh chứng)</span></p>@endforeach
                @if ($source->assessor_notes)<p class="text-base-content/80">Nhận xét: {{ $source->assessor_notes }}</p>@endif
                @if ($used->isEmpty() && $reasons->isEmpty() && ! $source->assessor_notes)<p class="text-base-content/70">Không ghi căn cứ</p>@endif
            </div>
        </li>
        @endforeach
    </ul>

    @if ($does || $goal)
    <details class="text-sm" @if ($loop->first && $goal) open @endif>
        <summary class="cursor-pointer w-fit text-base-content/80">Tiêu chí</summary>
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-3 mt-2">
            @if ($does)<div><h3 class="font-semibold">{{ $row['pending'] ? 'Được chấm' : 'Đang làm được' }}, {{ TwinOverview::levelLabel((int) $given) }}</h3><x-criterion-text :text="$does->description" class="mt-1" /></div>@endif
            @if ($goal)<div><h3 class="font-semibold">Cần làm được, {{ TwinOverview::levelLabel($need->target_level) }}</h3><x-criterion-text :text="$goal->description" class="mt-1" /></div>@endif
        </div>
    </details>
    @endif
</section>
@endforeach
@endsection

@extends('layouts.backend')
@section('title', $person->name . ', ' . $cycle->name)
@section('crumb', $person->name)

@section('content')
@php
    use Modules\Appraisal\Enums\AppraisalFormStatus as Status;
    use Modules\Appraisal\Support\CyclePeople;
    use Modules\Twin\Support\TwinOverview;

    $closed  = $person->tasks->where('form.status', Status::Completed)->values();
    $waiting = $person->tasks->firstWhere('form.status', Status::Submitted);
    $tone    = ['waiting' => 'border-l-warning', 'overdue' => 'border-l-error', 'gap' => 'border-l-warning', 'met' => 'border-l-success'][$person->group] ?? 'border-l-info';
@endphp

<div class="flex flex-wrap items-start justify-between gap-3 mt-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">{{ $person->name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $person->position ?? 'Chưa có hồ sơ vị trí' }} · <a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="link">{{ $cycle->name }}</a></p>
    </div>
    @if ($next)<a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $next->id]) }}" class="btn btn-sm">Người tiếp theo: {{ $next->name }}</a>@endif
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif

<section class="card bg-base-100 border border-base-200 border-l-4 {{ $tone }} p-5 mb-4" aria-label="Tình trạng">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-lg font-semibold">{{ CyclePeople::standing($person) }}</p>
        <div class="flex flex-wrap gap-2">
            @if ($person->result && $resultsUrl)<a href="{{ route('backend.twin.nodes.show', $person->result->firstNodeId) }}" class="btn btn-sm {{ $person->group === 'gap' ? 'btn-primary' : '' }}">{{ $person->group === 'gap' ? 'Xem còn thiếu gì' : 'Bản sao số' }}</a>@endif
            @if ($waiting)<a href="{{ route('backend.appraisal-forms.show', $waiting->form) }}" class="btn btn-primary btn-sm">Xem và chốt</a>@endif
        </div>
    </div>
    <div class="text-sm mt-3">@include('appraisal::cycles._tasks')</div>
</section>

@if ($rows->isNotEmpty())
<section class="card bg-base-100 border border-base-200" aria-labelledby="scores">
    <h2 id="scores" class="font-semibold p-5 pb-3">Điểm đã chốt trong đợt</h2>
    <div class="overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Năng lực</th>
            @foreach ($closed as $task)
            <th><a href="{{ route('backend.appraisal-forms.show', $task->form) }}" class="link link-hover">{{ $task->assessment_method->label() }}</a>@unless ($task->isSelfAssessment())<span class="block text-xs font-normal">{{ $task->assessor->full_name }}</span>@endunless</th>
            @endforeach
            <th>Kết quả của đợt</th><th>Vị trí cần</th><th>Kết luận</th></tr></thead>
        <tbody>
            @foreach ($rows as $row)
            <tr>
                <td class="font-semibold min-w-48">{{ $row['competency']->name ?? 'Không rõ' }}</td>
                @foreach ($closed as $task)<td>{{ $row['by_form'][$task->form->id] ?? 'Không chấm' }}</td>@endforeach
                <td>@if ($row['awaiting']) Chưa có @else <strong>{{ TwinOverview::levelLabel($row['level']) }}</strong>@if ($row['final_score'] !== null && $row['final_score'] != $row['level'])<span class="block text-xs text-base-content/70">Điểm {{ rtrim(rtrim(number_format($row['final_score'], 2, ',', ''), '0'), ',') }}, lấy cấp dưới</span>@endif @endif</td>
                <td>{{ $row['need'] ? TwinOverview::levelLabel($row['need']->target_level) : 'Không yêu cầu' }}@if ($row['need'] && ! $row['need']->is_mandatory)<span class="block text-xs text-base-content/70">Không bắt buộc</span>@endif</td>
                <td>@if ($row['awaiting']) Chờ quản lý hoặc chuyên gia chấm @elseif ($row['category'])<span class="badge badge-sm whitespace-nowrap {{ $row['need']->is_mandatory ? $row['category']->badgeClass() : 'badge-ghost' }}" title="{{ $row['category']->hint() }}">{{ $row['category']->label() }}</span>@endif</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    </div>
</section>
@endif
@endsection

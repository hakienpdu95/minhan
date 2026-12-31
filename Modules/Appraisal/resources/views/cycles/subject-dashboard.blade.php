@extends('layouts.backend')
@section('title', 'So điểm các nguồn, ' . $person->full_name)

@section('content')
@php use Modules\Appraisal\Enums\AssessmentMethod; use Modules\Twin\Support\TwinOverview; @endphp

<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div class="max-w-3xl">
        <h1 class="text-2xl font-bold text-base-content">So điểm các nguồn: {{ $person->full_name }}</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $cycle->name }} · {{ $roleProfile?->positionName() ?? 'Chưa có hồ sơ vị trí' }}. Chỉ gồm phiếu đã chốt của đợt này, để thấy người chấm nhìn khác nhau ở đâu.</p>
    </div>
    <div class="flex gap-2">
        @if ($twin && auth()->user()->can('viewAny', \Modules\Twin\Models\TwinStateNode::class))
        <a href="{{ route('backend.twin.nodes.show', $twin->firstNodeId) }}" class="btn btn-sm">Bản sao số</a>
        @endif
        <a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="btn btn-ghost btn-sm">Về đợt đánh giá</a>
    </div>
</div>

<section class="card bg-base-100 border border-base-200 overflow-x-auto" aria-label="Điểm từng năng lực">
    <table class="table table-sm">
        <thead><tr><th>Năng lực</th><th>Vị trí cần</th>@foreach (AssessmentMethod::cases() as $method)<th>{{ $method->label() }}</th>@endforeach<th>Kết quả của đợt</th><th>Kết luận</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
            <tr>
                <td class="font-semibold">{{ $row['competency']->name ?? 'Không rõ' }}</td>
                <td>{{ $row['need'] ? 'L' . $row['need']->target_level : 'Không yêu cầu' }}</td>
                @foreach (AssessmentMethod::cases() as $method)<td>{{ $row['by_method'][$method->value]->join(', ') ?: 'Chưa chấm' }}</td>@endforeach
                <td>@if ($row['awaiting']) Chưa có @else <strong>{{ TwinOverview::levelLabel($row['level']) }}</strong>@if ($row['final_score'] !== null && $row['final_score'] != $row['level']) <span class="text-xs text-base-content/70">điểm {{ rtrim(rtrim(number_format($row['final_score'], 2, ',', ''), '0'), ',') }}, lẻ thì lấy cấp dưới</span>@endif @endif</td>
                <td>@if ($row['awaiting']) Chờ quản lý hoặc chuyên gia chấm @elseif ($row['category']) <span class="badge badge-sm whitespace-nowrap {{ $row['category']->badgeClass() }}" title="{{ $row['category']->hint() }}">{{ $row['category']->label() }}</span>@endif</td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center py-6">Chưa có phiếu nào của người này được chốt trong đợt.</td></tr>
            @endforelse
        </tbody>
    </table>
</section>
@endsection

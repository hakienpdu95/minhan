@extends('layouts.backend')
@section('title', 'Giám sát đợt đánh giá')

@section('content')

@php
    $methods = \Modules\Appraisal\Enums\AssessmentMethod::cases();
@endphp

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Giám sát — {{ $cycle->name }}</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            <span class="badge badge-sm {{ $cycle->status->badgeClass() }}">{{ $cycle->status->label() }}</span>
        </p>
    </div>
    <div class="flex flex-wrap gap-2">
        @if($results && $resultsUrl)<a href="{{ $resultsUrl }}" class="btn btn-outline btn-sm">Bản sao số của đợt</a>@endif
        <a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="btn btn-ghost btn-sm">Quản lý phân công</a>
        <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>
</div>

@if($overdue->isNotEmpty())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <div>
        <p class="font-semibold mb-1">{{ $overdue->count() }} phân công đã quá hạn chưa nộp phiếu</p>
        <ul class="list-disc list-inside space-y-0.5">
            @foreach($overdue as $a)
            <li>
                {{ $a->subject->full_name }} — người chấm {{ $a->assessor->full_name }}
                ({{ $a->assessment_method->label() }}), hạn {{ $a->due_date->format('d/m/Y') }}
            </li>
            @endforeach
        </ul>
    </div>
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 mb-6">
    <div class="card-body">
        <h2 class="font-semibold">Tiến độ và kết quả từng người</h2>
        <p class="text-sm text-base-content/70 mb-3">Phiếu đã chốt cập nhật Bản sao số. Mở Bản sao số để xem còn thiếu gì so với yêu cầu của vị trí.</p>
        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Người được đánh giá</th>
                        @foreach($methods as $method)
                        <th>{{ $method->label() }}</th>
                        @endforeach
                        <th>Bản sao số</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($matrix as $row)
                    <tr>
                        <td class="font-medium">
                            <a href="{{ route('backend.appraisal-cycles.subjects.show', [$cycle, $row['subject']]) }}" class="link link-hover">
                                {{ $row['subject']->full_name }}
                            </a>
                        </td>
                        @foreach($methods as $method)
                        @php $assignment = $row['methods']->get($method->value); @endphp
                        <td>
                            @if(!$assignment)
                            <span class="badge badge-sm badge-ghost">Chưa phân công</span>
                            @elseif($assignment->form)
                            <a href="{{ route('backend.appraisal-forms.show', $assignment->form) }}"
                               class="badge badge-sm {{ $assignment->form->status->badgeClass() }}">
                                {{ $assignment->form->status->label() }}
                            </a>
                            @else
                            <span class="badge badge-sm badge-ghost">Chưa có phiếu</span>
                            @endif
                        </td>
                        @endforeach
                        @php $result = $results[$row['subject']->id] ?? null; @endphp
                        <td class="text-sm">
                            @if(!$result)
                            Chưa có
                            @else
                            {{ $result->required ? "Đạt {$result->met}/{$result->required} năng lực vị trí cần" : 'Có kết quả, chưa có yêu cầu để so' }}
                            @if($resultsUrl)<a href="{{ route('backend.twin.nodes.show', $result->firstNodeId) }}" class="link" aria-label="Xem Bản sao số của {{ $row['subject']->full_name }}">Xem</a>@endif
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="{{ count($methods) + 2 }}" class="text-center text-base-content/40 py-6">Chưa có phân công nào.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="card-body">
        <h2 class="font-semibold mb-3">Năng lực thiếu dữ liệu nhiều nhất</h2>
        @if($insufficientStats->isEmpty())
        <p class="text-sm text-base-content/40">Chưa có tiêu chí nào được đánh dấu "Chưa đủ dữ liệu" trong đợt này.</p>
        @else
        <div class="space-y-2">
            @foreach($insufficientStats as $stat)
            <div class="flex items-center justify-between border border-base-200 rounded-lg px-3 py-2">
                <span class="text-sm">{{ $stat['competency']->name ?? '—' }}</span>
                <span class="badge badge-warning badge-sm">{{ $stat['count'] }} lượt</span>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>

@endsection

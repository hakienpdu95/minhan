@extends('layouts.backend')
@section('title', 'Hàng chờ xác minh minh chứng')

@section('content')
@include('backend.partials.assessment-process')
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Hàng chờ xác minh</h1>
    <p class="text-sm text-base-content/70 mt-0.5">{{ $evidences->total() }} minh chứng đang chờ, bản nộp trước đứng trước. Mở từng minh chứng để xem tệp, tiêu chí và ra quyết định.</p>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>@endif

<div class="card bg-base-100 border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Minh chứng</th><th>Của ai</th><th>Chứng minh cho</th><th>Tệp</th><th>Ngày nộp</th><th></th></tr></thead>
        <tbody>
            @forelse ($evidences as $evidence)
            <tr>
                <td><span class="font-medium">{{ $evidence->title }}</span><span class="block text-xs text-base-content/70">{{ $evidence->evidence_category->label() }}{{ $evidence->description ? ': ' . Str::limit($evidence->description, 90) : '' }}</span></td>
                <td>{{ $evidence->person->full_name }}<span class="block text-xs text-base-content/70">{{ $evidence->organization->name }}</span></td>
                <td>
                    @forelse ($evidence->criterionMappings as $mapping)
                    <span class="block">{{ $mapping->criterion->proficiencyLevel->competencyVersion->competency->name }}, cấp {{ $mapping->criterion->proficiencyLevel->level_code }}</span>
                    @empty
                    <span class="text-base-content/70">Chưa gắn năng lực</span>
                    @endforelse
                </td>
                <td>{{ $evidence->files_count }}</td>
                <td class="whitespace-nowrap">{{ $evidence->received_at->format('d/m/Y') }}@if ($evidence->clarificationRequests->isNotEmpty())<span class="block text-xs">Đang chờ bổ sung</span>@endif</td>
                <td class="text-right"><a href="{{ route('backend.evidences.show', $evidence) }}" class="btn btn-primary btn-xs">{{ auth()->user()->can('verify', $evidence) ? 'Xem và duyệt' : 'Xem' }}</a></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center py-8">Không có minh chứng nào đang chờ xác minh.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

@if ($evidences->hasPages())<div class="mt-4">{{ $evidences->links() }}</div>@endif
@endsection

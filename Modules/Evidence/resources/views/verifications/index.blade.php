@extends('layouts.backend')
@section('title', 'Hàng chờ xác minh minh chứng')

@section('content')
@include('backend.partials.assessment-process')
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Hàng chờ xác minh</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Bản nộp trước đứng trước. Mở từng minh chứng để xem tệp và ra quyết định.</p>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>@endif

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
<form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
    <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-semibold mb-1">Tên minh chứng hoặc họ tên</span>
        <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
    <button class="btn btn-sm">Tìm</button>
</form>
<div class="overflow-x-auto border-t border-base-200 tabulator-daisy verification-queue" data-list-holder>
    <table class="table table-sm" data-list-table data-page="{{ $evidences->currentPage() }}" data-last-page="{{ $evidences->lastPage() }}" data-total="{{ $evidences->total() }}" data-size="{{ $evidences->perPage() }}">
        <thead><tr>
            <th data-sort="title" data-min="220" data-grow="3" data-rank="0">Minh chứng</th>
            <th data-sort="person" data-min="160" data-grow="2" data-rank="2">Của ai</th>
            <th data-min="200" data-grow="2" data-rank="3">Chứng minh cho</th>
            <th data-sort="files" data-width="80" data-rank="5">Tệp</th>
            <th data-sort="received" data-width="140" data-rank="4">Ngày nộp</th>
            <th data-width="130" data-align="right" data-rank="0"></th>
        </tr></thead>
        <tbody>
            @forelse ($evidences as $evidence)
            <tr>
                <td><a href="{{ route('backend.evidences.show', $evidence) }}" class="font-medium link link-hover">{{ $evidence->title }}</a><span class="block text-xs text-base-content/70">{{ $evidence->evidence_category->label() }}{{ $evidence->description ? ': ' . Str::limit($evidence->description, 90) : '' }}</span></td>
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
            <tr><td colspan="6" class="text-center py-8">{{ is_string(request('q')) && request('q') !== '' ? 'Không có minh chứng nào khớp.' : 'Không có minh chứng nào đang chờ xác minh.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div class="mt-4" data-list-links>{{ $evidences->links() }}</div>
@endsection

@include('backend.partials.list-table')

@push('styles')
    @vite(['Modules/Evidence/resources/assets/sass/evidence.scss'], 'build/backend')
@endpush

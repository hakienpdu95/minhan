@extends('layouts.backend')
@section('title', 'Tổng hợp khoảng cách')

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Tổng hợp khoảng cách</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Mỗi vị trí có bao nhiêu người đạt, chưa đạt từng năng lực bắt buộc. Bản đã chốt là căn cứ đặt đào tạo nâng cao.</p>
</div>

@foreach ($errors->all() as $error)<div class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach

@unless ($all)
<form method="POST" action="{{ route('backend.gap-summaries.store') }}" class="card bg-base-100 border border-base-200 p-4 mb-5 flex-row flex-wrap items-end gap-3">
    @csrf
    <label class="flex flex-col min-w-64"><span class="label-text text-xs font-medium mb-1">Vị trí</span>
        <select name="job_position_id" required class="select select-bordered select-sm"><option value="">Chọn vị trí</option>@foreach ($positions as $position)<option value="{{ $position->id }}" @selected(old('job_position_id') === $position->id)>{{ $position->name }}</option>@endforeach</select></label>
    <button class="btn btn-primary btn-sm">Lập bản tổng hợp</button>
    <p class="text-xs text-base-content/70 basis-full">{{ $positions->isEmpty() ? 'Đơn vị chưa có hồ sơ vị trí nào đang hiệu lực.' : 'Chỉ gồm người đang giữ vị trí và đã đồng ý cho dùng Bản sao số.' }}</p>
</form>
@endunless

<div class="card bg-base-100 border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr>@if ($all)<th>Đơn vị</th>@endif<th>Vị trí</th><th>Bản</th><th>Trạng thái</th><th>Người lập</th><th>Chốt</th><th></th></tr></thead>
        <tbody>
            @forelse ($summaries as $summary)
            <tr>
                @if ($all)<td>{{ $summary->organization->name }}</td>@endif
                <td>{{ $summary->jobPosition->name }}</td>
                <td>v{{ $summary->version_no }}</td>
                <td><span class="badge badge-sm {{ $summary->isFinalized() ? 'badge-success' : 'badge-warning' }}">{{ $summary->isFinalized() ? 'Đã chốt' : 'Nháp' }}</span></td>
                <td>{{ $summary->creator->name }}</td>
                <td>{{ $summary->finalized_at ? $summary->finalized_at->format('d/m/Y') . ', ' . $summary->finalizer->name : 'Chưa chốt' }}</td>
                <td class="text-right"><a href="{{ route('backend.gap-summaries.show', $summary) }}" class="btn btn-ghost btn-xs">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/70 py-8">Chưa có bản tổng hợp nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $summaries->links() }}</div>
@endsection

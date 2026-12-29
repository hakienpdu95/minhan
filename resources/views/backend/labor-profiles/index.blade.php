@extends('layouts.backend')
@section('title', 'Hồ sơ lao động')

@section('content')
@include('backend.partials.data-process')
<div class="flex items-start justify-between gap-3 mb-5"><div>
    <h1 class="text-2xl font-bold text-base-content">Hồ sơ lao động</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Chỉ hiện người đang đồng ý cho xử lý dữ liệu. Mỗi lần mở hồ sơ đều được ghi nhật ký.</p>
    </div>
    @if ($mayManage)<div class="flex gap-2"><a href="{{ route('backend.labor-profiles.create') }}" class="btn btn-primary btn-sm">Nhập hồ sơ</a>
    <a href="{{ route('backend.data-imports.labor.index') }}" class="btn btn-outline btn-sm">Nạp từ CSV</a></div>@endif
</div>

<form method="GET" class="flex flex-wrap items-end gap-3 mb-4">
    <label class="form-control"><span class="label-text text-xs font-medium mb-1">Kỳ</span>
        <select name="period" class="select select-bordered select-sm">
            <option value="">Tất cả</option>
            @foreach ($periods as $period)<option value="{{ $period->id }}" @selected(($filters['period'] ?? '') === $period->id)>{{ $period->code }}</option>@endforeach
        </select></label>
    <label class="form-control"><span class="label-text text-xs font-medium mb-1">Tình trạng việc làm</span>
        <select name="status" class="select select-bordered select-sm">
            <option value="">Tất cả</option>
            @foreach (\App\Enums\EmploymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected(($filters['status'] ?? '') === $status->value)>{{ $status->label() }}</option>@endforeach
        </select></label>
    <button class="btn btn-primary btn-sm">Lọc</button>
    <span class="text-sm text-base-content/50">{{ $profiles->total() }} hồ sơ{{ $hiddenCount > 0 ? ", {$hiddenCount} hồ sơ bị ẩn vì không còn đồng ý" : '' }}</span>
</form>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Họ tên</th><th>Kỳ</th><th>Năm sinh</th><th>Việc làm</th><th>Tính chất</th><th></th></tr></thead>
        <tbody>
            @forelse ($profiles as $profile)
            <tr>
                <td class="font-medium">{{ $profile->person->full_name }}</td>
                <td class="text-xs">{{ $profile->period->code }}</td>
                <td>{{ $profile->birth_year ?? '—' }}</td>
                <td>{{ $profile->employment_status?->label() ?? '—' }}</td>
                <td>{{ $profile->formality?->label() ?? '—' }}</td>
                <td class="text-right"><a href="{{ route('backend.labor-profiles.show', $profile) }}" class="btn btn-ghost btn-xs">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/50 py-8">Không có hồ sơ nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $profiles->links() }}</div>
@endsection

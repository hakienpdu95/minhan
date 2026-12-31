@extends('layouts.backend')
@section('title', 'Ứng viên')

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold">Ứng viên</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Đối chiếu trình độ, chứng chỉ, kinh nghiệm với điều kiện của vị trí. Hệ thống không xếp hạng và không loại ai.</p>
</div>
<div class="alert alert-warning py-2 px-4 mb-4 text-sm">Hiện chỉ nhận ứng viên giả lập. Không nhập họ tên, liên hệ hay thông tin của người thật.</div>
@include('backend.candidates._messages')

<div class="card bg-base-100 shadow-sm border border-base-200 mb-5"><div class="card-body p-4">
    <h2 class="font-semibold text-sm">Thêm ứng viên giả lập</h2>
    @if ($selectable->isEmpty())
    <p class="text-sm">Chưa có hồ sơ vị trí nào đang hiệu lực và có điều kiện đầu vào đã xác nhận. Mở một <a class="link link-primary" href="{{ route('backend.role-profiles.index') }}">hồ sơ vị trí</a>, xác nhận mục "Điều kiện đầu vào" rồi ban hành.</p>
    @else
    <form method="POST" action="{{ route('backend.candidates.store') }}" class="grid gap-3 sm:grid-cols-4 items-end">@csrf
        <div class="flex flex-col min-w-0 sm:col-span-2"><label for="role_profile_id" class="text-xs font-medium mb-1">Vị trí dự tuyển</label>
            <select id="role_profile_id" name="role_profile_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn vị trí</option>
                @foreach ($selectable as $item)<option value="{{ $item->id }}" @selected(old('role_profile_id', $profile) === $item->id)>{{ $item->positionName() }} – {{ $item->version }} ({{ $item->status->label() }})</option>@endforeach
            </select></div>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Ngày dự tuyển</span>
            <input type="date" name="applied_on" value="{{ old('applied_on', today()->toDateString()) }}" max="{{ today()->toDateString() }}" required class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-primary btn-sm">Thêm</button>
    </form>
    @endif
</div></div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    @if ($profiles->isNotEmpty())
    <form method="GET" class="p-4 pb-0"><label class="flex flex-col max-w-md"><span class="text-xs font-medium mb-1">Lọc theo vị trí</span>
        <select name="profile" class="select select-bordered select-sm w-full" onchange="this.form.submit()"><option value="">Tất cả vị trí</option>
            @foreach ($profiles as $item)<option value="{{ $item->id }}" @selected($profile === $item->id)>{{ $item->positionName() }} – {{ $item->version }} ({{ $item->status->label() }})</option>@endforeach
        </select></label></form>
    @endif
    <div class="overflow-x-auto"><table class="table table-sm">
        <thead><tr><th>Ứng viên</th><th>Vị trí</th><th>Ngày dự tuyển</th><th>Điều kiện bắt buộc</th></tr></thead>
        <tbody>
            @forelse ($candidates as $row)
            <tr>
                <td class="whitespace-nowrap"><a class="link link-primary font-mono" href="{{ route('backend.candidates.show', $row['candidate']) }}">{{ $row['candidate']->code }}</a></td>
                <td class="min-w-48">{{ $row['candidate']->roleProfile->positionName() }} <span class="text-xs text-base-content/70">{{ $row['candidate']->roleProfile->version }}</span></td>
                <td>{{ $row['candidate']->applied_on->format('d/m/Y') }}</td>
                <td>@include('backend.candidates._counts', ['counts' => $row['counts']])</td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center py-8 text-base-content/70">Chưa có ứng viên nào.</td></tr>
            @endforelse
        </tbody>
    </table></div>
    <div class="p-4">{{ $candidates->links() }}</div>
</div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

@extends('layouts.backend')
@section('title', 'Hồ sơ vị trí')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Hồ sơ vị trí</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Nhiệm vụ và yêu cầu năng lực theo từng phiên bản, theo bối cảnh doanh nghiệp</p>
    </div>
    @can('create', \Modules\RoleProfile\Models\RoleProfile::class)
    <a href="{{ route('backend.role-profiles.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Tạo hồ sơ vị trí
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

<form method="GET" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Tìm theo tên vị trí..."
                   class="input input-bordered input-sm w-full">
            <select name="status" class="select select-bordered select-sm w-full">
                <option value="">— Tất cả trạng thái —</option>
                @foreach($statuses as $s)
                <option value="{{ $s['value'] }}" {{ request('status') === $s['value'] ? 'selected' : '' }}>{{ $s['text'] }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline btn-sm">Lọc</button>
        </div>
    </div>
</form>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Vị trí</th>
                    <th>Phiên bản</th>
                    <th>Tổ chức</th>
                    <th>Nhiệm vụ</th>
                    <th>Yêu cầu năng lực</th>
                    <th>Trạng thái</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($roleProfiles as $roleProfile)
                <tr>
                    <td class="font-medium">{{ $roleProfile->jobPosition->name }}</td>
                    <td class="text-xs">{{ $roleProfile->version }}</td>
                    <td>{{ $roleProfile->organization?->name }}</td>
                    <td>{{ $roleProfile->tasks_count }}</td>
                    <td>{{ $roleProfile->competencies_count }}</td>
                    <td><span class="badge badge-sm {{ $roleProfile->status->badgeClass() }}">{{ $roleProfile->status->label() }}</span></td>
                    <td class="text-right">
                        <a href="{{ route('backend.role-profiles.edit', $roleProfile) }}" class="btn btn-ghost btn-xs">Sửa</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-base-content/40 py-6">Chưa có hồ sơ vị trí nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $roleProfiles->withQueryString()->links() }}</div>
</div>

@endsection

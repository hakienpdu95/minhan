@extends('layouts.backend')
@section('title', 'Chiến dịch Pilot')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Chiến dịch Pilot</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Quản lý lời mời và theo dõi onboarding người tham gia</p>
    </div>
    @can('create', \Modules\Campaign\Models\PilotCampaign::class)
    <a href="{{ route('backend.campaigns.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Tạo chiến dịch
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

<form method="GET" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Tìm theo tên chiến dịch..."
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
                    <th>Tên chiến dịch</th>
                    <th>Tổ chức chủ trì</th>
                    <th>Thời gian</th>
                    <th>Trạng thái</th>
                    <th>Người tham gia</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($campaigns as $campaign)
                <tr>
                    <td class="font-medium">{{ $campaign->name }}</td>
                    <td>{{ $campaign->organization?->name ?? 'THUCHOCVN (toàn hệ thống)' }}</td>
                    <td class="text-xs">
                        {{ $campaign->start_date->format('d/m/Y') }}
                        @if($campaign->end_date) — {{ $campaign->end_date->format('d/m/Y') }} @endif
                    </td>
                    <td><span class="badge badge-sm {{ $campaign->status->badgeClass() }}">{{ $campaign->status->label() }}</span></td>
                    <td>{{ $campaign->participants_count }}</td>
                    <td class="text-right">
                        <a href="{{ route('backend.campaigns.edit', $campaign) }}" class="btn btn-ghost btn-xs">Sửa</a>
                        <a href="{{ route('backend.campaigns.participants.index', $campaign) }}" class="btn btn-ghost btn-xs">Người tham gia</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có chiến dịch nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $campaigns->withQueryString()->links() }}</div>
</div>

@endsection

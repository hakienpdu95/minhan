@extends('layouts.backend')
@section('title', 'Đợt đánh giá năng lực')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Đợt đánh giá năng lực</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Phân công người chấm và theo dõi tiến độ chấm điểm năng lực</p>
    </div>
    @can('create', \Modules\Appraisal\Models\AppraisalCycle::class)
    <a href="{{ route('backend.appraisal-cycles.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Tạo đợt đánh giá
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

<form method="GET" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Tìm theo tên đợt đánh giá..."
                   class="input input-bordered input-sm w-full">
            <button type="submit" class="btn btn-outline btn-sm">Lọc</button>
        </div>
    </div>
</form>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Tên đợt</th>
                    <th>Chiến dịch Pilot</th>
                    <th>Thời gian</th>
                    <th>Trạng thái</th>
                    <th>Tiến độ</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($cycles as $cycle)
                @php
                    $total     = $cycle->assignments_count;
                    $submitted = $cycle->submitted_assignments_count;
                    $percent   = $total > 0 ? (int) round($submitted / $total * 100) : 0;
                @endphp
                <tr class="hover cursor-pointer" onclick="window.location='{{ route('backend.appraisal-cycles.edit', $cycle) }}'">
                    <td class="font-medium">{{ $cycle->name }}</td>
                    <td>{{ $cycle->campaign?->name ?? '—' }}</td>
                    <td class="text-xs">
                        {{ $cycle->start_date->format('d/m/Y') }}
                        @if($cycle->end_date) — {{ $cycle->end_date->format('d/m/Y') }} @endif
                    </td>
                    <td><span class="badge badge-sm {{ $cycle->status->badgeClass() }}">{{ $cycle->status->label() }}</span></td>
                    <td class="min-w-40">
                        @if($total > 0)
                        <div class="flex items-center gap-2">
                            <progress class="progress progress-primary w-24" value="{{ $percent }}" max="100"></progress>
                            <span class="text-xs text-base-content/60 whitespace-nowrap">{{ $submitted }}/{{ $total }} · {{ $percent }}%</span>
                        </div>
                        @else
                        <span class="text-xs text-base-content/40">Chưa có phân công</span>
                        @endif
                    </td>
                    <td class="text-right">
                        <a href="{{ route('backend.appraisal-cycles.dashboard', $cycle) }}" class="btn btn-ghost btn-xs" onclick="event.stopPropagation()">Giám sát</a>
                        <a href="{{ route('backend.appraisal-cycles.edit', $cycle) }}" class="btn btn-ghost btn-xs" onclick="event.stopPropagation()">Quản lý</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có đợt đánh giá nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="p-4">{{ $cycles->withQueryString()->links() }}</div>
</div>

@endsection

@extends('layouts.backend')
@section('title', $organization->name)


@section('content')

{{-- ── Page header ──────────────────────────────────────────────────────── --}}
<div class="flex flex-wrap items-start justify-between gap-4 mb-6">
    <div class="flex items-center gap-4 min-w-0">

        {{-- Avatar --}}
        <div class="w-12 h-12 rounded-xl bg-primary/10 flex items-center justify-center text-primary font-bold text-lg shrink-0 select-none">
            {{ mb_strtoupper(mb_substr($organization->name, 0, 1)) }}
        </div>

        {{-- Identity --}}
        <div class="min-w-0">
            <h1 class="text-2xl font-bold text-base-content leading-tight truncate">{{ $organization->name }}</h1>
            <div class="flex flex-wrap items-center gap-2 mt-1">
                @if ($organization->org_type)
                    <span class="badge {{ $organization->org_type->badgeClass() }} badge-sm">{{ $organization->org_type->label() }}</span>
                @endif
                <span class="badge {{ $organization->status->badgeClass() }} badge-sm">{{ $organization->status->label() }}</span>
                @if ($organization->industryLabel())
                    <span class="text-sm text-base-content/50">{{ $organization->industryLabel() }}</span>
                @endif
            </div>
        </div>

    </div>

    {{-- Actions --}}
    <div class="flex items-center gap-2 shrink-0">
        @can('update', $organization)
        <a href="{{ route('backend.organizations.versions', $organization) }}" class="btn btn-ghost btn-sm gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
            </svg>
            Lịch sử version
        </a>
        <a href="{{ route('backend.organizations.edit', $organization) }}" class="btn btn-primary btn-sm gap-2">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
            </svg>
            Chỉnh sửa
        </a>
        @endcan
    </div>
</div>

{{-- ── Content ───────────────────────────────────────────────────────────── --}}
<div class="grid grid-cols-1 xl:grid-cols-[1fr_268px] gap-6 items-start">

    {{-- ── Cột chính ──────────────────────────────────────────────────── --}}
    <div class="space-y-5">

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">

            {{-- Tổng quan --}}
            <div class="card bg-base-100 shadow-sm border border-base-200">
                <div class="card-body">

                    <h2 class="card-title text-base mb-5">
                        <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                        Tổng quan
                    </h2>

                    <dl class="space-y-4 text-sm">

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Mã số thuế</dt>
                            <dd class="font-medium font-mono">
                                {{ $organization->tax_code ?: 'Chưa cập nhật' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Loại tổ chức</dt>
                            <dd class="font-medium">
                                {{ $organization->org_type?->label() ?? 'Chưa xác định' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Lĩnh vực / Ngành nghề</dt>
                            <dd class="font-medium">
                                {{ $organization->industryLabel() ?: 'Chưa cập nhật' }}
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Tổ chức trực thuộc</dt>
                            <dd class="font-medium">
                                @if ($organization->parent)
                                    <a href="{{ route('backend.organizations.show', $organization->parent) }}" class="link link-primary no-underline hover:underline">{{ $organization->parent->name }}</a>
                                @else
                                    <span class="text-base-content/30 font-normal">Tổ chức độc lập</span>
                                @endif
                            </dd>
                        </div>

                    </dl>

                </div>
            </div>

            {{-- Liên hệ --}}
            <div class="card bg-base-100 shadow-sm border border-base-200">
                <div class="card-body">

                    <h2 class="card-title text-base mb-5">
                        <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        Liên hệ
                    </h2>

                    <dl class="space-y-4 text-sm">

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Địa chỉ</dt>
                            <dd class="font-medium">
                                @if ($organization->full_address)
                                    {{ $organization->full_address }}{{ $organization->country ? ' (' . $organization->country . ')' : '' }}
                                @elseif ($organization->address || $organization->province)
                                    {{ implode(', ', array_filter([$organization->address, $organization->ward?->name, $organization->province?->name])) }}{{ $organization->country ? ' (' . $organization->country . ')' : '' }}
                                @else
                                    <span class="text-base-content/30 font-normal">Chưa cập nhật</span>
                                @endif
                            </dd>
                        </div>

                        @if ($organization->industrialZone)
                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Khu công nghiệp / khu kinh tế</dt>
                            <dd class="font-medium">{{ $organization->industrialZone->name }}</dd>
                        </div>
                        @endif

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Website</dt>
                            <dd class="font-medium">
                                @if($organization->website)
                                    <a href="{{ $organization->website }}" target="_blank" rel="noopener"
                                       class="link link-primary no-underline hover:underline break-all">{{ $organization->website }}</a>
                                @else
                                    <span class="text-base-content/30 font-normal">Chưa cập nhật</span>
                                @endif
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Email</dt>
                            <dd class="font-medium">
                                @if($organization->email)
                                    <a href="mailto:{{ $organization->email }}" class="link link-primary font-normal no-underline hover:underline">{{ $organization->email }}</a>
                                @else
                                    <span class="text-base-content/30 font-normal">Chưa cập nhật</span>
                                @endif
                            </dd>
                        </div>

                        <div>
                            <dt class="text-xs font-semibold text-base-content/40 uppercase tracking-wide mb-1">Điện thoại</dt>
                            <dd class="font-medium">
                                @if($organization->phone)
                                    <a href="tel:{{ $organization->phone }}" class="hover:text-primary transition-colors">{{ $organization->phone }}</a>
                                @else
                                    <span class="text-base-content/30 font-normal">Chưa cập nhật</span>
                                @endif
                            </dd>
                        </div>

                    </dl>

                </div>
            </div>

        </div>

        {{-- Mô tả (chỉ render nếu có) --}}
        @if ($organization->description)
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">

                <h2 class="card-title text-base mb-5">
                    <svg class="w-4 h-4 text-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    Mô tả
                </h2>

                <div class="text-sm text-base-content/80 rich-content leading-relaxed">
                    {!! sanitize_rich_text($organization->description) !!}
                </div>

            </div>
        </div>
        @endif

    </div>{{-- /cột chính --}}

    {{-- ── Sidebar ──────────────────────────────────────────────────────── --}}
    <div class="space-y-4">

        {{-- Thông tin hệ thống --}}
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body">

                <h3 class="font-semibold text-sm mb-4">Thông tin hệ thống</h3>

                <dl class="space-y-3 text-sm">
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-base-content/50 shrink-0">Trạng thái</dt>
                        <dd>
                            @if ($organization->status->value === 'active')
                                <span class="badge badge-success badge-sm">Hoạt động</span>
                            @elseif ($organization->status->value === 'suspended')
                                <span class="badge badge-error badge-sm">Tạm khóa</span>
                            @else
                                <span class="badge badge-ghost badge-sm">Không hoạt động</span>
                            @endif
                        </dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-base-content/50 shrink-0">Thành viên</dt>
                        <dd class="font-semibold">{{ number_format($organization->members_count) }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-base-content/50 shrink-0">Ngày tạo</dt>
                        <dd class="text-right">{{ $organization->created_at->format('d/m/Y') }}</dd>
                    </div>
                    <div class="flex items-center justify-between gap-4">
                        <dt class="text-base-content/50 shrink-0">Cập nhật</dt>
                        <dd class="text-right text-base-content/60">{{ $organization->updated_at->diffForHumans() }}</dd>
                    </div>
                </dl>

            </div>
        </div>

        {{-- Thao tác --}}
        <div class="card bg-base-100 shadow-sm border border-base-200">
            <div class="card-body p-2">

                <a href="{{ route('backend.users.index', ['org' => $organization->id]) }}"
                   class="flex items-center justify-between gap-2 rounded-xl px-3 py-2.5 hover:bg-base-200/70 transition-colors group">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-base-content/40 group-hover:text-primary transition-colors shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span class="text-sm font-medium">Danh sách thành viên</span>
                    </div>
                    <svg class="w-3.5 h-3.5 text-base-content/30 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

                <a href="{{ route('backend.organizations.index') }}"
                   class="flex items-center justify-between gap-2 rounded-xl px-3 py-2.5 hover:bg-base-200/70 transition-colors group">
                    <div class="flex items-center gap-2.5">
                        <svg class="w-4 h-4 text-base-content/40 group-hover:text-primary transition-colors shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                        </svg>
                        <span class="text-sm font-medium">Tất cả tổ chức</span>
                    </div>
                    <svg class="w-3.5 h-3.5 text-base-content/30 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                    </svg>
                </a>

            </div>
        </div>

    </div>{{-- /sidebar --}}

</div>{{-- /grid --}}

{{-- ── Thành viên gần đây ────────────────────────────────────────────────── --}}
@if ($members->isNotEmpty())
<div class="card bg-base-100 shadow-sm border border-base-200 mt-5">
    <div class="card-body p-0">

        <div class="flex items-center justify-between px-5 py-4 border-b border-base-200">
            <h2 class="font-semibold text-sm flex items-center gap-2">
                <svg class="w-4 h-4 text-base-content/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                </svg>
                Thành viên gần đây
            </h2>
            <a href="{{ route('backend.users.index', ['org' => $organization->id]) }}"
               class="btn btn-ghost btn-xs gap-1">
                Xem tất cả
                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr class="text-xs text-base-content/40 uppercase tracking-wide">
                        <th>Thành viên</th>
                        <th>Phòng ban</th>
                        <th>Vai trò</th>
                        <th>Ngày tham gia</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $m)
                    <tr class="hover">
                        <td>
                            <div class="flex items-center gap-2.5">
                                <div class="w-7 h-7 rounded-full bg-base-300 flex items-center justify-center text-xs font-semibold shrink-0">
                                    {{ mb_strtoupper(mb_substr($m->user?->name ?? '?', 0, 1)) }}
                                </div>
                                <div>
                                    <p class="font-medium text-sm leading-tight">{{ $m->user?->name ?? '—' }}</p>
                                    <p class="text-xs text-base-content/50 leading-tight">{{ $m->user?->email ?? '' }}</p>
                                </div>
                            </div>
                        </td>
                        <td class="text-sm text-base-content/70">{{ $m->user?->department ?? '—' }}</td>
                        <td><span class="badge badge-ghost badge-sm">{{ $m->role }}</span></td>
                        <td class="text-sm text-base-content/50">{{ $m->joined_at?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </div>
</div>
@endif

{{-- ── Chiến dịch Pilot ─────────────────────────────────────────────────── --}}
@can('viewAny', \Modules\Campaign\Models\PilotCampaign::class)
@if ($organization->recentCampaigns->isNotEmpty())
<div class="card bg-base-100 shadow-sm border border-base-200 mt-5">
    <div class="card-body p-0">

        <div class="flex items-center justify-between px-5 py-4 border-b border-base-200">
            <h2 class="font-semibold text-sm flex items-center gap-2">
                <svg class="w-4 h-4 text-base-content/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/>
                </svg>
                Chiến dịch Pilot
            </h2>
            <a href="{{ route('backend.campaigns.index') }}" class="btn btn-ghost btn-xs gap-1">
                Xem tất cả
                <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="table table-sm">
                <thead>
                    <tr class="text-xs text-base-content/40 uppercase tracking-wide">
                        <th>Chiến dịch</th>
                        <th>Trạng thái</th>
                        <th>Bắt đầu</th>
                        <th>Kết thúc</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($organization->recentCampaigns as $c)
                    <tr class="hover">
                        <td><a href="{{ route('backend.campaigns.edit', $c) }}" class="link link-primary no-underline hover:underline font-medium text-sm">{{ $c->name }}</a></td>
                        <td><span class="badge badge-sm {{ $c->status->badgeClass() }}">{{ $c->status->label() }}</span></td>
                        <td class="text-sm text-base-content/50">{{ $c->start_date->format('d/m/Y') }}</td>
                        <td class="text-sm text-base-content/50">{{ $c->end_date?->format('d/m/Y') ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

    </div>
</div>
@endif
@endcan

@endsection

@extends('layouts.backend')
@section('title', 'Khung năng lực')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Từ điển năng lực (CFM)</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Khung → Miền → Năng lực → Mức thành thạo (M1–M5) → Tiêu chí</p>
    </div>
    @can('create', \Modules\CompetencyFramework\Models\CompetencyFramework::class)
    <a href="{{ route('backend.competency-frameworks.create') }}" class="btn btn-primary btn-sm gap-1.5">
        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
        </svg>
        Tạo khung mới
    </a>
    @endcan
</div>

@if(session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="card-body p-0 overflow-x-auto">
        <table class="table">
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên khung</th>
                    <th>Phiên bản</th>
                    <th>Trạng thái</th>
                    <th class="text-center">Số miền</th>
                    <th class="text-right">Hành động</th>
                </tr>
            </thead>
            <tbody>
                @forelse($frameworks as $framework)
                <tr>
                    <td class="font-mono text-sm">{{ $framework->code }}</td>
                    <td>{{ $framework->name }}</td>
                    <td>{{ $framework->version }}</td>
                    <td><span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span></td>
                    <td class="text-center">{{ $framework->domains_count }}</td>
                    <td class="text-right">
                        <a href="{{ route('backend.competency-frameworks.edit', $framework) }}" class="btn btn-ghost btn-xs">Mở</a>
                        @can('delete', $framework)
                        <form method="POST" action="{{ route('backend.competency-frameworks.destroy', $framework) }}"
                              class="inline" onsubmit="return confirm('Xóa khung năng lực phiên bản &quot;{{ $framework->version }}&quot;?');">
                            @csrf @method('DELETE')
                            <button type="submit" class="btn btn-ghost btn-xs text-error">Xóa</button>
                        </form>
                        @endcan
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center text-base-content/50 py-8">Chưa có khung năng lực nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

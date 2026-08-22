@extends('layouts.backend')
@section('title', 'Danh mục nghề nghiệp')

@section('content')

<div class="flex flex-wrap items-center justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Danh mục nghề nghiệp Việt Nam</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Quyết định 34/2020/QĐ-TTg — 1503 mã, 5 cấp, chỉ đọc</p>
    </div>
</div>

<form method="GET" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    <div class="card-body p-4">
        <div class="flex gap-3">
            <input type="text" name="search" value="{{ $search }}" placeholder="Tìm theo mã hoặc tên nghề..."
                   class="input input-bordered input-sm w-full">
            <button type="submit" class="btn btn-outline btn-sm">Tìm</button>
            @if($search)
            <a href="{{ route('backend.job-categories.index') }}" class="btn btn-ghost btn-sm">Xóa tìm kiếm</a>
            @endif
        </div>
    </div>
</form>

@if(!$search)
<div class="text-xs text-base-content/50 mb-3 flex flex-wrap items-center gap-1">
    <a href="{{ route('backend.job-categories.index') }}" class="link link-hover">Gốc</a>
    @foreach($breadcrumbs as $crumb)
    <span>/</span>
    <a href="{{ route('backend.job-categories.index', ['parent' => $crumb->id]) }}" class="link link-hover">{{ $crumb->code }} — {{ $crumb->name }}</a>
    @endforeach
</div>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Tên nghề</th>
                    @if($search)<th>Cấp</th>@endif
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                <tr>
                    <td class="font-mono text-xs">{{ $item->code }}</td>
                    <td>{{ $item->name }}</td>
                    @if($search)<td class="text-xs">Cấp {{ $item->level_depth }}</td>@endif
                    <td class="text-right whitespace-nowrap">
                        @if($item->children_count > 0)
                        <a href="{{ route('backend.job-categories.index', ['parent' => $item->id]) }}" class="btn btn-ghost btn-xs">
                            Xem {{ $item->children_count }} mục con →
                        </a>
                        @endif
                        <a href="{{ route('backend.job-positions.create', ['job_category_code' => $item->code]) }}" class="btn btn-ghost btn-xs">
                            Tạo vị trí từ mã này
                        </a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="{{ $search ? 4 : 3 }}" class="text-center text-base-content/40 py-6">Không có mục nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

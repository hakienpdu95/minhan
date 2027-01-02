@extends('layouts.backend')
@section('title', 'Đồng ý Bản sao số')

@section('content')
@include('backend.partials.assessment-process')
@php
    $unitQuery = $organizations && $unit ? ['organization_id' => $unit->id] : [];
    $tiles     = [[null, 'Đang giữ vị trí', 'all', 'Người cần được đánh giá'], ['missing', 'Chưa đồng ý', 'missing', 'Chưa nộp minh chứng, chưa chấm được'], ['agreed', 'Đã đồng ý', 'agreed', 'Dùng được dữ liệu năng lực']];
@endphp
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Đồng ý Bản sao số{{ $unit ? ': ' . $unit->name : '' }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Người có tài khoản tự đồng ý ở mục "Đồng ý của tôi". Người không có tài khoản thì ký phiếu giấy, bạn ghi lại ở đây.</p>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif

@if ($organizations)
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4 max-w-xl">
    <div class="flex flex-col grow"><label for="organization" class="text-xs font-medium mb-1">Đơn vị</label>
        <select id="organization" name="organization_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chọn đơn vị</option>
            @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected($unit?->id === $item->id)>{{ $item->name }}</option>@endforeach</select></div>
    <button class="btn btn-sm">Xem</button>
</form>
@endif

@if ($unit)
<nav aria-label="Lọc theo tình trạng" class="grid grid-cols-1 sm:grid-cols-3 gap-3 mb-5">
    @foreach ($tiles as [$key, $label, $count, $note])
    <a href="{{ route('backend.twin-consents.index', array_filter(['state' => $key]) + $unitQuery) }}" @if ($state === $key) aria-current="true" @endif class="card bg-base-100 border p-4 hover:border-primary {{ $state === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $label }}</span>
        <b class="text-2xl my-0.5">{{ number_format($counts[$count], 0, ',', '.') }}</b>
        <span class="text-xs text-base-content/70">{{ $note }}</span>
    </a>
    @endforeach
</nav>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
        @foreach ($unitQuery + array_filter(['state' => $state]) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Họ tên</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <noscript><button class="btn btn-sm">Lọc</button></noscript>
    </form>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $people->currentPage() }}" data-last-page="{{ $people->lastPage() }}" data-total="{{ $people->total() }}" data-size="{{ $people->perPage() }}" class="table table-sm">
        <thead><tr><th data-sort="name" data-min="160" data-grow="2" data-rank="0">Người lao động</th><th data-min="180" data-grow="2" data-rank="3">Vị trí</th><th data-min="150" data-rank="2">Tài khoản</th><th data-min="150" data-rank="1">Đồng ý</th><th data-width="118" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($people as $person)
            @php([$has, $last] = [in_array($person->id, $agreed, true), $person->consents->first()])
            <tr>
                <td class="font-medium">{{ $person->full_name }}</td>
                <td>{{ $person->memberships->pluck('position.name')->filter()->join(', ') }}</td>
                <td>{{ $person->user_id ? 'Có, tự đồng ý được' : 'Không có, cần phiếu giấy' }}</td>
                <td>@if ($has)<span class="badge badge-sm badge-success">Đã đồng ý</span>@else<span class="badge badge-sm badge-warning">{{ $last ? $last->statusLabel() : 'Chưa đồng ý' }}</span>@endif
                    @if ($last)<p class="text-xs text-base-content/70 mt-1">Từ {{ $last->granted_at->format('d/m/Y') }}</p>@endif</td>
                <td>@if ($has)<a href="{{ route('backend.paper-consents.show', $last) }}" class="btn btn-outline btn-xs" aria-label="Xem đồng ý của {{ $person->full_name }}">Xem</a>
                    @else<a href="{{ route('backend.paper-consents.create-twin', ['person' => $person->id] + $unitQuery) }}" class="btn btn-primary btn-xs" aria-label="Ghi phiếu của {{ $person->full_name }}">Ghi phiếu</a>@endif</td>
            </tr>
            @empty
            <tr><td colspan="5" class="text-center text-base-content/70 py-8">{{ request('q') ? 'Không có ai khớp.' : ['missing' => 'Ai đang giữ vị trí cũng đã đồng ý.', 'agreed' => 'Chưa có ai đồng ý.'][$state] ?? 'Chưa có ai được gán vị trí trong đơn vị. Hãy gán vị trí ở mục Tài khoản trước.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $people->links() }}</div>
@include('backend.partials.list-table')
@else
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70">Chọn đơn vị để xem.</div>
@endif
<x-form-widgets />
@endsection

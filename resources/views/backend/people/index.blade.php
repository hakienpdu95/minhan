@extends('layouts.backend')
@section('title', 'Nhân sự và vị trí')

@section('content')
@include('backend.partials.assessment-process')
@php
    use App\Support\UnitPeople as Stuck;
    $unitQuery = $organizations && $unit ? ['organization_id' => $unit->id] : [];
    $tiles     = [[null, 'Tất cả', 'Đang thuộc đơn vị'], [Stuck::NO_POSITION, 'Chưa có vị trí', 'Gán vị trí để biết cần năng lực gì'], [Stuck::NO_CONSENT, 'Chưa đồng ý Bản sao số', 'Có vị trí, chưa dùng được dữ liệu'], [Stuck::NO_EVIDENCE, 'Chưa nộp minh chứng', 'Đã đồng ý, chưa có gì để chấm']];
    $empty     = [Stuck::NO_POSITION => 'Ai cũng đã có vị trí.', Stuck::NO_CONSENT => 'Ai đang giữ vị trí cũng đã đồng ý.', Stuck::NO_EVIDENCE => 'Ai đủ điều kiện cũng đã nộp minh chứng.'];
@endphp
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Nhân sự và vị trí{{ $unit ? ': ' . $unit->name : '' }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Mỗi người cần có vị trí, đã đồng ý và đã nộp minh chứng thì mới đánh giá được.</p>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm">{{ $errors->first() }}</div>@endif

@if ($organizations)
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4 max-w-xl">
    <div class="flex flex-col grow"><label for="organization" class="text-xs font-medium mb-1">Đơn vị</label>
        <select id="organization" name="organization_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chọn đơn vị</option>
            @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected($unit?->id === $item->id)>{{ $item->name }}</option>@endforeach</select></div>
    <button class="btn btn-sm">Xem</button>
</form>
@endif

@if ($unit)
<nav aria-label="Lọc theo tình trạng" class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
    @foreach ($tiles as [$key, $label, $note])
    <a href="{{ route('backend.people.index', array_filter(['state' => $key]) + $unitQuery) }}" @if ($state === $key) aria-current="true" @endif class="card bg-base-100 border p-4 hover:border-primary {{ $state === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $label }}</span>
        <b class="text-2xl my-0.5">{{ number_format($counts[$key ?? 'all'], 0, ',', '.') }}</b>
        <span class="text-xs text-base-content/70">{{ $note }}</span>
    </a>
    @endforeach
</nav>
@if (in_array($state, [Stuck::NO_PROFILE, Stuck::NO_FRAMEWORK], true))
<div class="alert py-2 px-4 mb-4 text-sm flex flex-wrap justify-between gap-2">
    <span>Đang lọc: <strong>{{ Stuck::LABELS[$state] }}</strong>. Sửa ở hồ sơ vị trí, không phải ở từng người.</span>
    <span class="flex gap-2">@if ($link = \App\Support\Navigation::link('backend.role-profiles.index', auth()->user()))<a href="{{ $link }}" class="btn btn-primary btn-xs">Mở hồ sơ vị trí</a>@endif<a href="{{ route('backend.people.index', $unitQuery) }}" class="btn btn-ghost btn-xs">Bỏ lọc</a></span>
</div>
@endif

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <div class="flex flex-wrap items-end justify-between gap-3 p-4">
        <form method="GET" data-list-filters class="grow sm:max-w-xs">
            @foreach ($unitQuery + array_filter(['state' => $state]) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Họ tên</span>
                <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
            <noscript><button class="btn btn-sm">Lọc</button></noscript>
        </form>
        @if ($positions)
        <form id="confirm-form" method="POST" action="{{ route('backend.people.assign') }}" class="flex flex-wrap items-end gap-3">@csrf
            @foreach ($unitQuery as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <label class="flex items-center gap-2 text-sm h-8"><input type="checkbox" class="checkbox checkbox-xs"
                onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn cả trang</label>
            <div class="flex flex-col w-64"><label for="position_id" class="text-xs font-medium mb-1">Vị trí cho người đã chọn</label>
                <select id="position_id" name="position_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn vị trí</option>
                    @foreach ($positions as $position)<option value="{{ $position->id }}">{{ $position->name }}</option>@endforeach
                    <option value="none">Bỏ vị trí đang giữ</option></select></div>
            <button class="btn btn-primary btn-sm">Gán vị trí</button>
        </form>
        @endif
    </div>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $people->currentPage() }}" data-last-page="{{ $people->lastPage() }}" data-total="{{ $people->total() }}" data-size="{{ $people->perPage() }}" class="table table-sm">
        <thead><tr>@if ($positions)<th data-width="56" data-rank="0">Chọn</th>@endif<th data-sort="name" data-min="150" data-grow="2" data-rank="0">Họ tên</th><th data-min="170" data-grow="2" data-rank="1">Vị trí</th><th data-min="110" data-rank="3">Tài khoản</th><th data-min="140" data-rank="2">Bản sao số</th><th data-width="150" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($people as $person)
            @php([$has, $last, $held] = [in_array($person->id, $agreed, true), $person->consents->first(), $person->memberships->pluck('position.name')->filter()->join(', ')])
            <tr>
                @if ($positions)<td><input type="checkbox" name="ids[]" value="{{ $person->id }}" form="confirm-form" aria-label="Chọn {{ $person->full_name }}" class="checkbox checkbox-xs"></td>@endif
                <td class="font-medium">{{ $person->full_name }}@if ($person->merged_into_person_id)<span class="block text-xs font-normal text-base-content/70">Hồ sơ cũ đã gộp</span>@endif</td>
                <td>@if ($held !== ''){{ $held }}@else<span class="text-base-content/70">Chưa có vị trí</span>@endif</td>
                <td>{{ $person->user_id ? 'Có' : 'Không có' }}</td>
                <td>@if ($has)<span class="badge badge-sm badge-success">Đã đồng ý</span>@else<span class="badge badge-sm badge-warning">{{ $last ? $last->statusLabel() : 'Chưa đồng ý' }}</span>@endif
                    @if (! $has && $person->user_id)<span class="block text-xs text-base-content/70 mt-1">Tự đồng ý được</span>@endif</td>
                <td>@if ($has && $state === Stuck::NO_EVIDENCE && $maySubmitFor)<a href="{{ route('backend.evidences.create', ['person_id' => $person->id]) }}" class="btn btn-primary btn-xs" aria-label="Nộp minh chứng thay {{ $person->full_name }}">Nộp thay</a>
                    @elseif ($has)<a href="{{ route('backend.paper-consents.show', $last) }}" class="btn btn-outline btn-xs" aria-label="Xem đồng ý của {{ $person->full_name }}">Xem đồng ý</a>
                    @else<a href="{{ route('backend.paper-consents.create-twin', ['person' => $person->id] + $unitQuery) }}" class="btn btn-outline btn-xs" aria-label="Ghi phiếu đồng ý của {{ $person->full_name }}">Ghi phiếu</a>@endif</td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/70 py-8">{{ request('q') ? 'Không có ai khớp.' : $empty[$state] ?? 'Không có ai trong danh sách.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $people->links() }}</div>
@include('backend.partials.list-table')
@if ($positions)<p class="text-xs text-base-content/70 mt-3">Đổi vị trí không sửa kết quả, phiếu đã chốt, bản tổng hợp hay đơn đào tạo đã có. Lần đổi được ghi vào nhật ký.</p>@endif
@else
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70">Chọn đơn vị để xem.</div>
@endif
<x-form-widgets />
@endsection

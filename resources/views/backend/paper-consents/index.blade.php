@extends('layouts.backend')
@section('title', 'Phiếu đồng ý giấy')

@section('content')
@include('backend.partials.data-process')
@php
    $twin   = $purpose === \App\Enums\ConsentPurpose::CompetencyTwin;
    $link   = fn (?string $key) => route('backend.paper-consents.index', array_filter(['period' => $period?->id, 'state' => $key, 'purpose' => $twin ? $purpose->value : null]));
    $number = fn (int $n) => number_format($n, 0, ',', '.');
    $tiles  = [
        [null, 'Tất cả phiếu', 'all', 'Gồm cả phiếu đã hết hiệu lực'],
        ['active', 'Đang hiệu lực', 'active', 'Được dùng dữ liệu'],
        ['waiting', 'Chưa có hồ sơ', 'waiting', 'Trong kỳ đang làm'],
        ['expiring', 'Sắp hết hạn', 'expiring', 'Trong 30 ngày tới'],
        ['ended', 'Hết hiệu lực', 'ended', 'Đã rút, đã thay hoặc hết hạn'],
    ];
    if ($twin) {
        unset($tiles[2]); // hồ sơ lao động không thuộc mục đích này
    }
    $empty  = ['active' => 'Không có phiếu nào đang hiệu lực.', 'waiting' => 'Ai có phiếu còn hiệu lực cũng đã có hồ sơ trong kỳ này.', 'expiring' => 'Không có phiếu nào sắp hết hạn.', 'ended' => 'Không có phiếu nào hết hiệu lực.'][$state] ?? 'Chưa có phiếu nào.';
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Phiếu đồng ý giấy</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $twin ? 'Phải có phiếu còn hiệu lực thì mới nộp minh chứng, chấm và xem kết quả năng lực được.' : 'Người lao động phải có phiếu còn hiệu lực thì mới nhập được hồ sơ.' }}</p>
    </div>
    <a href="{{ route($twin ? 'backend.paper-consents.create-twin' : 'backend.paper-consents.create') }}" class="btn btn-primary btn-sm">Ghi nhận phiếu</a>
</div>

<nav aria-label="Mục đích" class="tabs tabs-border mb-4">
    @foreach (\App\Enums\ConsentPurpose::onPaper() as $item)
    <a href="{{ route('backend.paper-consents.index', array_filter(['period' => $period?->id, 'purpose' => $item->value])) }}" @class(['tab', 'tab-active' => $item === $purpose]) @if ($item === $purpose) aria-current="page" @endif>{{ $item->label() }}</a>
    @endforeach
</nav>

<nav aria-label="Nhóm phiếu" class="grid grid-cols-2 lg:grid-cols-5 gap-3 mb-5">
    @foreach ($tiles as [$key, $label, $count, $note])
    <a href="{{ $link($key) }}" @if ($state === $key) aria-current="true" @endif class="card bg-base-100 border p-4 hover:border-primary {{ $state === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $label }}</span>
        <b class="text-2xl my-0.5">{{ $number($counts[$count]) }}</b>
        <span class="text-xs text-base-content/70">{{ $note }}</span>
    </a>
    @endforeach
</nav>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="period" value="{{ $period?->id }}">
        @if ($twin)<input type="hidden" name="purpose" value="{{ $purpose->value }}">@endif
        @if ($state)<input type="hidden" name="state" value="{{ $state }}">@endif
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Họ tên hoặc mã phiếu</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <div class="flex flex-col w-full sm:w-64"><label for="category" class="text-xs font-medium mb-1">Đồng ý cho dùng</label>
            <select id="category" name="category" autocomplete="off" class="select select-bordered select-sm w-full ts-init"><option value="">Tất cả</option>
                @foreach ($purpose->categories() as $case)<option value="{{ $case->value }}" @selected($category === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></div>
        <noscript><button class="btn btn-sm">Lọc</button></noscript>
    </form>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $consents->currentPage() }}" data-last-page="{{ $consents->lastPage() }}" data-total="{{ $consents->total() }}" data-size="{{ $consents->perPage() }}" class="table table-sm">
        <thead><tr><th data-sort="name" data-min="160" data-grow="2" data-rank="0">Người lao động</th>@if ($manyOrganizations)<th data-min="140" data-rank="6">Tổ chức</th>@endif<th data-min="140" data-rank="3">Mã phiếu</th><th data-sort="signed" data-width="108" data-rank="4">Ngày ký</th><th data-min="160" data-grow="2" data-rank="5">Đồng ý cho dùng</th><th data-sort="expires" data-width="138" data-rank="2">Hiệu lực</th>@unless ($twin)<th data-width="136" data-rank="1">Hồ sơ trong kỳ</th>@endunless<th data-width="92" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($consents as $consent)
            @php
                $allowed = $consent->scopes->where('is_allowed', true);
                $record  = $consent->person->laborProfiles->first();
            @endphp
            <tr>
                <td><p class="font-medium">{{ $consent->person->full_name }}</p>@if ($consent->person->merged_into_person_id)<p class="text-xs text-base-content/70">Dòng đã gộp</p>@endif
                    @if ($consent->allows(\App\Enums\DataCategory::NationalId))<p class="text-xs text-base-content/70">{{ $consent->person->identifiers->first()?->masked() }}</p>@endif</td>
                @if ($manyOrganizations)<td>{{ $consent->organization->name }}</td>@endif
                <td>{{ $consent->proof_reference }}</td>
                <td>{{ $consent->granted_at->format('d/m/Y') }}</td>
                <td>{{ $allowed->map(fn ($s) => $s->data_category->label())->join(', ') ?: '–' }}</td>
                <td>@include('backend.paper-consents._status')
                    @if ($consent->withdrawn_at === null)<p class="text-xs text-base-content/70 mt-1">{{ $consent->expires_at ? 'Đến ' . $consent->expires_at->format('d/m/Y') : 'Không thời hạn' }}</p>@endif</td>
                @unless ($twin)
                <td>
                    @if ($record && $mayView && $consent->allows(\App\Enums\DataCategory::LaborProfile))<a href="{{ route('backend.labor-profiles.show', $record) }}" class="link">Xem hồ sơ</a>
                    @elseif ($record) Đã có
                    @elseif ($mayEnter && $consent->allows(\App\Enums\DataCategory::LaborProfile))<a href="{{ route('backend.labor-profiles.create', ['consent' => $consent->id, 'period' => $period->id]) }}" class="btn btn-primary btn-xs">Nhập hồ sơ</a>
                    @else <span class="text-base-content/70">Chưa có</span>@endif
                </td>
                @endunless
                <td><a href="{{ route('backend.paper-consents.show', $consent) }}" class="btn btn-outline btn-xs" aria-label="Xem phiếu của {{ $consent->person->full_name }}">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center text-base-content/70 py-8">{{ request('q') || $category ? 'Không có phiếu nào khớp.' : $empty }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $consents->links() }}</div>
@include('backend.partials.list-table')
@endsection

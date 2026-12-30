@extends('layouts.backend')
@section('title', 'Nhu cầu tuyển dụng')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\RecruitmentDemandStatus as Status;
    $canManage  = $editable && auth()->user()->can('demand.manage');
    $canConfirm = $editable && auth()->user()->can('demand.confirm');
    $number     = fn ($n) => number_format((int) $n, 0, ',', '.');
    $live       = $totals->except(Status::Cancelled->value);
    $tiles      = [
        [null, 'Tất cả nhu cầu', $totals->sum('demands'), $live->sum('people'), 'người, không tính đã hủy'],
        [Status::Planned->value, 'Chờ xác nhận', $totals[Status::Planned->value]->demands ?? 0, $totals[Status::Planned->value]->people ?? 0, 'người dự kiến'],
        [Status::Confirmed->value, 'Đã xác nhận', $totals[Status::Confirmed->value]->demands ?? 0, $totals[Status::Confirmed->value]->people ?? 0, 'người, được tính vào cầu'],
        [Status::Cancelled->value, 'Đã hủy', $totals[Status::Cancelled->value]->demands ?? 0, $totals[Status::Cancelled->value]->people ?? 0, 'người, không tính nữa'],
    ];
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Nhu cầu tuyển dụng</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $reviews ? 'Thẩm định nhu cầu do các tổ chức trong địa bàn của bạn khai báo.' : 'Số người tổ chức của bạn cần tuyển trong kỳ, theo nghề và xã nơi làm việc.' }}</p>
    </div>
    @if ($canManage)
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('backend.data-imports.demands.index', ['period' => $period->id]) }}" class="btn btn-outline btn-sm">Nạp từ CSV</a>
        <a href="{{ route('backend.recruitment-demands.create', ['period' => $period->id]) }}" class="btn btn-primary btn-sm">Thêm nhu cầu</a>
    </div>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70">Chưa có kỳ báo cáo nào.</div>
@else
<nav aria-label="Nhóm nhu cầu" class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    @foreach ($tiles as [$key, $label, $count, $people, $note])
    <a href="{{ route('backend.recruitment-demands.index', array_filter(['period' => $period->id, 'status' => $key])) }}" @if ($status === $key) aria-current="true" @endif class="card bg-base-100 border p-4 hover:border-primary {{ $status === $key ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $label }}</span>
        <b class="text-2xl my-0.5">{{ $number($count) }}</b>
        <span class="text-xs text-base-content/70">{{ $number($people) }} {{ $note }}</span>
    </a>
    @endforeach
</nav>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <div class="flex flex-wrap items-end justify-between gap-3 p-4">
        <form method="GET" data-list-filters class="flex items-end gap-3 grow sm:max-w-sm">
            <input type="hidden" name="period" value="{{ $period->id }}">
            @if ($status)<input type="hidden" name="status" value="{{ $status }}">@endif
            <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">{{ $reviews ? 'Nghề, xã hoặc tổ chức' : 'Nghề hoặc xã' }}</span>
                <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
            <noscript><button class="btn btn-sm">Lọc</button></noscript>
        </form>
        @if ($canConfirm && in_array($status, [null, Status::Planned->value], true))
        <form id="confirm-form" method="POST" action="{{ route('backend.recruitment-demands.confirm') }}" class="flex flex-wrap items-center gap-3"
              onsubmit="return confirm('Xác nhận các dòng đã chọn?')">@csrf
            <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" class="checkbox checkbox-xs"
                onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn tất cả trong trang</label>
            <button class="btn btn-success btn-sm">Xác nhận dòng đã chọn</button>
        </form>
        @endif
    </div>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $demands->currentPage() }}" data-last-page="{{ $demands->lastPage() }}" data-total="{{ $demands->total() }}" data-size="{{ $demands->perPage() }}" class="table table-sm">
        <thead><tr>@if ($canConfirm)<th data-width="58" data-rank="0">Chọn</th>@endif @if ($reviews)<th data-min="140" data-sort="organization" data-rank="3">Tổ chức</th>@endif<th data-sort="job" data-min="150" data-grow="2" data-rank="0">Nghề</th><th data-sort="ward" data-min="142" data-rank="4">Nơi làm việc</th><th data-sort="quantity" data-width="106" data-align="right" data-rank="1">Số người</th><th data-min="170" data-grow="2" data-rank="5">Yêu cầu</th><th data-sort="status" data-width="126" data-rank="2">Trạng thái</th><th data-width="{{ $canManage ? 118 : 92 }}" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($demands as $demand)
            @php
                $planned = $demand->status === Status::Planned;
                $main    = array_filter([$demand->min_qualification_level?->label(), $demand->payRange() ? 'lương ' . $demand->payRange() : null, $demand->needed_by ? 'cần trước ' . $demand->needed_by->format('d/m/Y') : null, $demand->competencies->isNotEmpty() ? $demand->competencies->count() . ' năng lực' : null]);
                $name    = $demand->jobCategory->name . ', ' . $demand->ward->name;
            @endphp
            <tr>
                @if ($canConfirm)<td>@if ($planned && $demand->entered_by !== auth()->id())<input type="checkbox" name="ids[]" value="{{ $demand->id }}" form="confirm-form" aria-label="Chọn {{ $name }}" class="checkbox checkbox-xs">@endif</td>@endif
                @if ($reviews)<td>{{ $demand->organization->name }}</td>@endif
                <td><p class="font-medium">{{ $demand->jobCategory->name }}</p><p class="text-xs text-base-content/70">{{ $demand->jobCategory->code }}</p></td>
                <td>{{ $demand->ward->name }}<p class="text-xs text-base-content/70">{{ $demand->ward->province->name }}</p></td>
                <td>{{ $number($demand->quantity) }}</td>
                <td>{{ $main ? Str::ucfirst(implode(', ', $main)) : 'Chưa ghi yêu cầu' }}
                    @if ($planned && $main && ($missing = $demand->missing()))<p class="text-xs text-base-content/70 mt-0.5">Chưa ghi {{ implode(', ', $missing) }}</p>@endif</td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $demand->status->badgeClass() }}">{{ $demand->status->label() }}</span>
                    @if ($canConfirm && $planned && $demand->entered_by === auth()->id())<p class="text-xs text-base-content/70 mt-1">Bạn nhập, cần người khác xác nhận</p>@endif
                    @if ($demand->confirmed_at)<p class="text-xs text-base-content/70 mt-1">{{ $demand->confirmer?->name }}, {{ $demand->confirmed_at->format('d/m/Y') }}</p>@endif</td>
                <td><a href="{{ route('backend.recruitment-demands.show', $demand) }}" class="btn btn-outline btn-xs" aria-label="Xem {{ $name }}">Xem</a>
                    @if ($canManage && $planned)<a href="{{ route('backend.recruitment-demands.edit', $demand) }}" class="btn btn-ghost btn-xs" aria-label="Sửa {{ $name }}">Sửa</a>@endif</td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center text-base-content/70 py-8">{{ request('q') ? 'Không có nhu cầu nào khớp.' : ($status ? 'Không có nhu cầu nào trong nhóm này.' : 'Chưa có nhu cầu nào trong kỳ này.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $demands->links() }}</div>
@include('backend.partials.list-table')
@endif
@endsection

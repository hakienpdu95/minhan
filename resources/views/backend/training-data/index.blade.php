@extends('layouts.backend')
@section('title', 'Dữ liệu đào tạo')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\TrainingDataStatus as Status;
    $offerings = $type === 'offerings';
    $number    = fn ($n) => $n === null ? 'chưa có số' : number_format((int) $n, 0, ',', '.');
    $page      = fn (array $query = []) => route('backend.training-data.index', array_filter(['type' => $type, 'period' => $period?->id, ...$query]));
    $note      = fn ($group) => $offerings ? "Chỉ tiêu {$number($group->a)}, tốt nghiệp {$number($group->b)}" : "{$number($group->a)} thiết bị, dùng được {$number($group->b)}" . ($groups["gap"]->n ? " (chỉ tính dòng đã kiểm kê)" : "");
    $tiles     = [
        [[], $offerings ? 'Tất cả ngành' : 'Tất cả thiết bị', $groups['all']->n, $note($groups['all'])],
        [['status' => Status::Pending->value], 'Chờ xác nhận', $groups['pending']->n, $note($groups['pending'])],
        [['status' => Status::Confirmed->value], 'Đã xác nhận', $groups['confirmed']->n, $note($groups['confirmed'])],
        [['gap' => 1], $offerings ? 'Chưa gắn nghề' : 'Chưa kiểm kê', $groups['gap']->n, $offerings ? 'Không so được với nhu cầu' : 'Chưa biết số còn dùng được'],
    ];
    $here      = array_filter(['status' => $status, 'gap' => $gap ? 1 : null]);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Dữ liệu đào tạo</h1>
        <p class="text-sm text-base-content/70 mt-0.5">{{ $province ? 'Số liệu do các cơ sở đào tạo khai báo.' : 'Ngành đang dạy, chỉ tiêu, số tốt nghiệp và thiết bị thực hành của tổ chức bạn.' }}</p>
    </div>
    @if ($canManage)
    <div class="flex flex-wrap gap-2">
        <a href="{{ route("backend.data-imports.{$type}.index", ['period' => $period->id]) }}" class="btn btn-outline btn-sm">Nạp từ CSV</a>
        <a href="{{ route('backend.training-data.create', ['type' => $type, 'period' => $period->id]) }}" class="btn btn-primary btn-sm">{{ $offerings ? 'Thêm ngành' : 'Thêm thiết bị' }}</a>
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
<div role="tablist" class="tabs tabs-border mb-4">
    <a role="tab" href="{{ $page(['type' => 'offerings']) }}" class="tab {{ $offerings ? 'tab-active' : '' }}">Ngành đang dạy</a>
    <a role="tab" href="{{ $page(['type' => 'equipment']) }}" class="tab {{ $offerings ? '' : 'tab-active' }}">Thiết bị thực hành</a>
</div>

<nav aria-label="Nhóm số liệu" class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-5">
    @foreach ($tiles as [$query, $label, $count, $text])
    <a href="{{ $page($query) }}" @if ($here == $query) aria-current="true" @endif class="card bg-base-100 border p-4 hover:border-primary {{ $here == $query ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $label }}</span>
        <b class="text-2xl my-0.5">{{ $number($count) }}</b>
        <span class="text-xs text-base-content/70">{{ $count || $query === ['gap' => 1] ? $text : 'Không có dòng nào' }}</span>
    </a>
    @endforeach
</nav>

<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <div class="flex flex-wrap items-end justify-between gap-3 p-4">
        <form method="GET" data-list-filters class="flex items-end gap-3 grow sm:max-w-sm">
            <input type="hidden" name="period" value="{{ $period->id }}">
            <input type="hidden" name="type" value="{{ $type }}">
            @foreach ($here as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
            <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">{{ $offerings ? 'Ngành, nghề' : 'Thiết bị, ngành' }}{{ $province ? ' hoặc tổ chức' : '' }}</span>
                <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
            <noscript><button class="btn btn-sm">Lọc</button></noscript>
        </form>
        @if ($canConfirm && $status !== Status::Confirmed->value)
        <form id="confirm-form" method="POST" action="{{ route('backend.training-data.confirm', $type) }}" class="flex flex-wrap items-center gap-3" onsubmit="return confirm('Xác nhận các dòng đã chọn?')">@csrf
            <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" class="checkbox checkbox-xs"
                onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn tất cả trong trang</label>
            <button class="btn btn-success btn-sm">Xác nhận dòng đã chọn</button>
        </form>
        @endif
    </div>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $rows->currentPage() }}" data-last-page="{{ $rows->lastPage() }}" data-total="{{ $rows->total() }}" data-size="{{ $rows->perPage() }}" class="table table-sm">
        <thead><tr>@if ($canConfirm)<th data-width="58" data-rank="0">Chọn</th>@endif @if ($province)<th data-sort="organization" data-min="130" data-rank="3">Tổ chức</th>@endif
            @if ($offerings)<th data-sort="name" data-min="150" data-grow="2" data-rank="0">Ngành đào tạo</th><th data-min="140" data-grow="2" data-rank="5">Nghề ra làm</th><th data-sort="first" data-width="106" data-align="right" data-rank="1">Chỉ tiêu</th><th data-sort="second" data-width="118" data-align="right" data-rank="4">Tốt nghiệp</th>
            @else<th data-sort="name" data-min="150" data-grow="2" data-rank="0">Thiết bị</th><th data-min="140" data-grow="2" data-rank="5">Ngành sử dụng</th><th data-sort="first" data-width="106" data-align="right" data-rank="1">Số lượng</th><th data-sort="second" data-width="118" data-align="right" data-rank="4">Dùng được</th>@endif
            <th data-sort="status" data-width="132" data-rank="2">Trạng thái</th><th data-width="{{ $canManage ? 118 : 92 }}" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
            @php
                $pending = $row->status === Status::Pending;
                $name    = $offerings ? $row->academicMajor->name : $row->name;
                $none    = new \Illuminate\Support\HtmlString('<span class="text-base-content/70">Chưa có</span>');
            @endphp
            <tr>
                @if ($canConfirm)<td>@if ($pending && $row->entered_by !== auth()->id())<input type="checkbox" name="ids[]" value="{{ $row->id }}" form="confirm-form" aria-label="Chọn {{ $name }}" class="checkbox checkbox-xs">@endif</td>@endif
                @if ($province)<td>{{ $row->organization->name }}</td>@endif
                <td><p class="font-medium">{{ $name }}</p>@if ($offerings)<p class="text-xs text-base-content/70">{{ $row->academicMajor->code }}, {{ $row->academicMajor->levelLabel() }}</p>@endif</td>
                @if ($offerings)
                <td>@if ($row->jobCategory){{ $row->jobCategory->name }}<p class="text-xs text-base-content/70">{{ $row->jobCategory->code }}</p>@else<span class="text-base-content/70">Chưa gắn nghề</span>@endif</td>
                <td>{{ $row->enrollment_quota === null ? $none : $number($row->enrollment_quota) }}</td><td>{{ $row->graduates === null ? $none : $number($row->graduates) }}</td>
                @else
                <td>@if ($row->academicMajor){{ $row->academicMajor->name }}<p class="text-xs text-base-content/70">{{ $row->academicMajor->code }}, {{ $row->academicMajor->levelLabel() }}</p>@else Dùng chung @endif</td>
                <td>{{ $number($row->quantity) }}</td><td>{{ $row->usable_quantity === null ? $none : $number($row->usable_quantity) }}</td>
                @endif
                <td><span class="badge badge-sm whitespace-nowrap {{ $row->status->badgeClass() }}">{{ $row->status->label() }}</span>
                    @if ($canConfirm && $pending && $row->entered_by === auth()->id())<p class="text-xs text-base-content/70 mt-1">Bạn nhập, cần người khác xác nhận</p>@endif
                    @if ($row->confirmed_at)<p class="text-xs text-base-content/70 mt-1">{{ $row->confirmer?->name }}, {{ $row->confirmed_at->format('d/m/Y') }}</p>@endif</td>
                <td><a href="{{ route('backend.training-data.show', [$type, $row]) }}" class="btn btn-outline btn-xs" aria-label="Xem {{ $name }}">Xem</a>
                    @if ($canManage && $pending && (\App\Support\AreaScope::allOrganizations(auth()->user()) || $row->organization_id === $ownId))<a href="{{ route('backend.training-data.edit', [$type, $row]) }}" class="btn btn-ghost btn-xs" aria-label="Sửa {{ $name }}">Sửa</a>@endif</td>
            </tr>
            @empty
            <tr><td colspan="9" class="text-center text-base-content/70 py-8">{{ request('q') ? 'Không có dòng nào khớp.' : ($here ? 'Không có dòng nào trong nhóm này.' : 'Chưa có số liệu nào trong kỳ này.') }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $rows->links() }}</div>
@include('backend.partials.list-table')
@endif
@endsection

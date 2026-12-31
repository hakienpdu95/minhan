@extends('layouts.backend')
@section('title', 'Hồ sơ lao động')

@section('content')
@include('backend.partials.data-process')
<div class="flex flex-wrap items-start justify-between gap-3 mb-5"><div>
    <h1 class="text-2xl font-bold text-base-content">Hồ sơ lao động</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Chỉ hiện người đang đồng ý cho xử lý dữ liệu. Mỗi lần mở hồ sơ đều được ghi nhật ký.</p>
    </div>
    @if ($mayManage)<div class="flex gap-2"><a href="{{ route('backend.labor-profiles.create', ['period' => $period->id]) }}" class="btn btn-primary btn-sm">Nhập hồ sơ</a>
    <a href="{{ route('backend.data-imports.labor.index', ['period' => $period->id]) }}" class="btn btn-outline btn-sm">Nạp từ CSV</a></div>@endif
</div>

@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@if ($tally)
<section class="card bg-base-100 border border-base-200 px-5 py-3 mb-4 text-sm grid gap-3" aria-label="Xác nhận hồ sơ">
    <p><b>{{ $tally->sentence() }}.</b> Chỉ hồ sơ đã xác nhận mới được tính vào số tổng hợp.</p>
    @if ($units->isNotEmpty())
    <form method="POST" action="{{ route('backend.labor-profiles.confirm-many') }}" class="flex flex-wrap items-end gap-2" onsubmit="return confirm('Xác nhận mọi hồ sơ đủ thông tin và không có điểm bất thường của đơn vị này?')">@csrf
        <input type="hidden" name="period_id" value="{{ $period->id }}">
        <div class="flex flex-col w-full sm:w-64"><label for="unit" class="text-xs font-medium mb-1">Xác nhận theo đơn vị</label>
            <select id="unit" name="unit" required autocomplete="off" class="select select-bordered select-sm w-full ts-init">
                @foreach ($units as $unit)<option value="{{ $unit->ward_code }}">{{ $unit->name }}</option>@endforeach
            </select></div>
        <button class="btn btn-outline btn-sm">Xác nhận hồ sơ đủ điều kiện</button>
        <span class="text-xs text-base-content/70 basis-full">Hồ sơ thiếu thông tin, có điểm bất thường, hoặc do chính bạn nhập thì không được xác nhận theo cách này.</span>
    </form>
    @endif
    @if ($carry && $carry['count'] > 0)
    <form method="POST" action="{{ route('backend.labor-profiles.carry') }}" class="flex flex-wrap items-center gap-2" onsubmit="return confirm('Chép hồ sơ từ kỳ trước sang kỳ này? Hồ sơ chép sang vẫn phải rà lại và xác nhận.')">@csrf
        <input type="hidden" name="period_id" value="{{ $period->id }}">
        <span>{{ number_format($carry['count'], 0, ',', '.') }} người có hồ sơ ở {{ $carry['from'] }} nhưng chưa có trong kỳ này.</span>
        <button class="btn btn-outline btn-sm">Chép từ kỳ trước</button>
    </form>
    @endif
</section>
@endif

@if ($hiddenCount > 0)<p class="text-sm text-base-content/70 mb-3">{{ number_format($hiddenCount, 0, ',', '.') }} hồ sơ bị ẩn vì không còn đồng ý.</p>@endif
<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" data-list-filters class="flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="period" value="{{ $period?->id }}">
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Họ tên</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <div class="flex flex-col w-full sm:w-52"><label for="status" class="text-xs font-medium mb-1">Tình trạng việc làm</label>
            <select id="status" name="status" autocomplete="off" class="select select-bordered select-sm w-full ts-init"><option value="">Tất cả</option>
                @foreach (\App\Enums\EmploymentStatus::cases() as $case)<option value="{{ $case->value }}" @selected(($filters['status'] ?? '') === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></div>
        <div class="flex flex-col w-full sm:w-44"><label for="confirmation" class="text-xs font-medium mb-1">Xác nhận</label>
            <select id="confirmation" name="confirmation" autocomplete="off" class="select select-bordered select-sm w-full ts-init"><option value="">Tất cả</option>
                @foreach (\App\Enums\LaborProfileStatus::cases() as $case)<option value="{{ $case->value }}" @selected(($filters['confirmation'] ?? '') === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></div>
        <noscript><button class="btn btn-sm">Lọc</button></noscript>
    </form>
<div data-list-holder class="list-table tabulator-daisy border-t border-base-200 rounded-b-2xl overflow-x-auto">
    <table data-list-table data-page="{{ $profiles->currentPage() }}" data-last-page="{{ $profiles->lastPage() }}" data-total="{{ $profiles->total() }}" data-size="{{ $profiles->perPage() }}" class="table table-sm">
        <thead><tr><th data-sort="name" data-min="160" data-grow="2" data-rank="0">Họ tên</th><th data-sort="birth" data-width="118" data-rank="3">Năm sinh</th><th data-sort="status" data-min="150" data-rank="1">Việc làm</th><th data-min="130" data-rank="3">Tính chất</th><th data-min="140" data-rank="0">Xác nhận</th><th data-width="92" data-rank="0">Thao tác</th></tr></thead>
        <tbody>
            @forelse ($profiles as $profile)
            <tr>
                <td><span class="font-medium">{{ $profile->person->full_name }}</span></td>
                <td>{{ $profile->birth_year ?? '–' }}</td>
                <td>{{ $profile->employment_status?->label() ?? '–' }}</td>
                <td>{{ $profile->formality?->label() ?? '–' }}</td>
                <td><span class="badge badge-sm {{ $profile->status->badgeClass() }}">{{ $profile->status->label() }}</span>@if ($profile->carried_from_id && $profile->status === \App\Enums\LaborProfileStatus::Pending)<span class="block text-xs text-base-content/70">Chép từ kỳ trước</span>@endif</td>
                <td class="text-right"><a href="{{ route('backend.labor-profiles.show', $profile) }}" class="btn btn-outline btn-xs">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/70 py-8">Chưa có hồ sơ nào trong kỳ này.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
</section>
<div data-list-links class="mt-4">{{ $profiles->links() }}</div>
@include('backend.partials.list-table')
@endsection

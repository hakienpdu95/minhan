@extends('layouts.backend')
@section('title', 'Dữ liệu đào tạo')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\TrainingDataStatus as Status;
    $offerings = $type === 'offerings';
    $number    = fn ($n) => $n === null ? '–' : number_format((int) $n, 0, ',', '.');
    $value     = fn (string $field) => old($field, $editing?->{$field});
    $page      = fn (array $query) => route('backend.training-data.index', ['type' => $type, 'period' => $period?->id, ...$query]);
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Dữ liệu đào tạo</h1>
        <p class="text-sm text-base-content/50 mt-0.5">{{ $province ? 'Số liệu do các cơ sở đào tạo khai báo.' : 'Ngành đang dạy, chỉ tiêu, số tốt nghiệp và thiết bị thực hành của tổ chức bạn.' }}</p>
    </div>
    @if ($period)
    <form method="GET" class="flex flex-wrap items-end gap-2"><input type="hidden" name="type" value="{{ $type }}">
        @if ($canManage)<a href="{{ route("backend.data-imports.{$type}.index", ['period' => $period->id]) }}" class="btn btn-outline btn-sm">Nạp từ CSV</a>@endif
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()"><option value="">Tất cả</option>
                @foreach (Status::cases() as $case)<option value="{{ $case->value }}" @selected($status === $case->value)>{{ $case->label() }}</option>@endforeach
            </select></label>
    </form>
    @endif
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/50">Chưa có kỳ báo cáo nào.</div>
@else
<div role="tablist" class="tabs tabs-border mb-4">
    <a role="tab" href="{{ $page(['type' => 'offerings']) }}" class="tab {{ $offerings ? 'tab-active' : '' }}">Ngành đang dạy</a>
    <a role="tab" href="{{ $page(['type' => 'equipment']) }}" class="tab {{ $offerings ? '' : 'tab-active' }}">Thiết bị thực hành</a>
</div>

@if ($period->status !== \App\Enums\ReportingPeriodStatus::Draft)
<div class="alert py-2 px-4 mb-4 text-sm">Kỳ {{ $period->code }} đang ở trạng thái "{{ $period->status->label() }}" nên chỉ xem được.</div>
@endif

@if ($canManage)
<form id="training-form" method="POST" action="{{ $editing ? route('backend.training-data.update', [$type, $editing]) : route('backend.training-data.store', $type) }}" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    @csrf
    @if ($editing) @method('PUT') @else <input type="hidden" name="period_id" value="{{ $period->id }}"> @endif
    <div class="card-body p-4 grid gap-3 items-end md:grid-cols-6">
        @if ($organizations && ! $editing)
        <label class="flex flex-col md:col-span-6"><span class="label-text text-xs font-medium mb-1">Tổ chức</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn tổ chức</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
        @unless ($offerings)
        <label class="flex flex-col md:col-span-3"><span class="label-text text-xs font-medium mb-1">Tên thiết bị</span>
            <input type="text" name="name" value="{{ $value('name') }}" maxlength="255" required placeholder="VD: Máy tiện CNC" class="input input-bordered input-sm w-full"></label>
        @endunless
        @if ($offerings && $editing)
        <p class="md:col-span-3 text-sm">Đang sửa: <b>{{ $major?->optionLabel() }}</b></p>
        @else
        <div class="flex flex-col min-w-0 md:col-span-3"><label for="academic_major_id" class="label-text text-xs font-medium mb-1">{{ $offerings ? 'Ngành, nghề đào tạo' : 'Ngành sử dụng (bỏ trống nếu dùng chung)' }}</label>
            <select id="academic_major_id" name="academic_major_id" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ route('backend.api.academic-majors.options', ['level' => 'any']) }}">
                <option value="">Gõ mã hoặc tên ngành</option>
                @if ($major)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
            </select></div>
        @endif
        @if ($offerings)
        <div class="flex flex-col min-w-0 md:col-span-3"><label for="job_category_id" class="label-text text-xs font-medium mb-1">Nghề người học ra làm (nếu xác định được)</label>
            <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init">
                <option value="">Chưa xác định</option>
                @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected($value('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
            </select></div>
        @endif
        @foreach ($offerings ? ['enrollment_quota' => 'Chỉ tiêu tuyển sinh', 'graduates' => 'Số tốt nghiệp trong kỳ'] : ['quantity' => 'Số lượng hiện có', 'usable_quantity' => 'Còn sử dụng được'] as $field => $label)
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">{{ $label }}</span>
            <input type="number" name="{{ $field }}" value="{{ $value($field) }}" min="0" max="999999" @required($field === 'quantity') @if ($field !== 'quantity') placeholder="Chưa có số liệu" @endif class="input input-bordered input-sm w-full"></label>
        @endforeach
        <div class="flex gap-2 justify-end md:col-span-2">
            @if ($editing)<a href="{{ $page([]) }}" class="btn btn-ghost btn-sm">Hủy</a>@endif
            <button class="btn btn-primary btn-sm">{{ $editing ? 'Lưu' : 'Thêm' }}</button>
        </div>
    </div>
</form>
@endif

<div class="flex flex-wrap items-center justify-between gap-3 mb-3">
<p class="text-sm text-base-content/60">
    @if ($offerings) Chỉ tiêu <b>{{ $number($totals->a) }}</b> · Tốt nghiệp <b>{{ $number($totals->b) }}</b> người
    @else Tổng <b>{{ $number($totals->a) }}</b> · Còn sử dụng được <b>{{ $number($totals->b) }}</b> thiết bị (chỉ tính dòng đã kiểm kê)
    @endif
    · Đã xác nhận <b>{{ $number($statuses[Status::Confirmed->value] ?? 0) }}/{{ $number($statuses->sum()) }}</b> dòng
</p>
@if ($canConfirm)
<form id="confirm-form" method="POST" action="{{ route('backend.training-data.confirm', $type) }}" class="flex items-center gap-3" onsubmit="return confirm('Xác nhận các dòng đã chọn?')">@csrf
    <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" class="checkbox checkbox-xs"
        onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn tất cả trong trang</label>
    <button class="btn btn-success btn-sm">Xác nhận dòng đã chọn</button>
</form>
@endif
</div>
<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr>@if ($canConfirm)<th></th>@endif @if ($province)<th>Tổ chức</th>@endif
            @if ($offerings)<th>Ngành, nghề đào tạo</th><th>Nghề ra làm</th><th>Chỉ tiêu</th><th>Tốt nghiệp</th>
            @else<th>Thiết bị</th><th>Ngành sử dụng</th><th>Số lượng</th><th>Còn dùng được</th>@endif
            <th>Trạng thái</th><th>Nguồn</th><th></th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
            <tr>
                @if ($canConfirm)<td>@if ($row->status === Status::Pending && $row->entered_by !== auth()->id())<input type="checkbox" name="ids[]" value="{{ $row->id }}" form="confirm-form" aria-label="Chọn dòng" class="checkbox checkbox-xs">@endif</td>@endif
                @if ($province)<td>{{ $row->organization->name }}</td>@endif
                @if ($offerings)
                <td>{{ $row->academicMajor->optionLabel() }}</td>
                <td>{{ $row->jobCategory ? $row->jobCategory->code . ' – ' . $row->jobCategory->name : '–' }}</td>
                <td>{{ $number($row->enrollment_quota) }}</td><td>{{ $number($row->graduates) }}</td>
                @else
                <td>{{ $row->name }}</td>
                <td>{{ $row->academicMajor?->optionLabel() ?? 'Dùng chung' }}</td>
                <td>{{ $number($row->quantity) }}</td><td>{{ $number($row->usable_quantity) }}</td>
                @endif
                <td><span class="badge badge-sm whitespace-nowrap {{ $row->status->badgeClass() }}">{{ $row->status->label() }}</span>
                    @if ($canConfirm && $row->status === Status::Pending && $row->entered_by === auth()->id())<p class="text-xs text-base-content/60 mt-1">Bạn nhập, cần người khác xác nhận</p>@endif
                    @if ($row->confirmed_at)<p class="text-xs text-base-content/60 mt-1">{{ $row->confirmer?->name }} · {{ $row->confirmed_at->format('d/m/Y') }}</p>@endif</td>
                <td class="text-xs">{{ $row->dataSource->name }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($canConfirm && $row->status === Status::Confirmed)
                    <form method="POST" action="{{ route('backend.training-data.reopen', [$type, $row]) }}" class="inline">@csrf<button class="btn btn-ghost btn-xs">Mở lại</button></form>
                    @endif
                    @if ($canManage && $row->status === Status::Pending && ($organizations || $row->organization_id === $ownId))
                    <a href="{{ $page(['edit' => $row->id]) }}" class="btn btn-ghost btn-xs">Sửa</a>
                    <form method="POST" action="{{ route('backend.training-data.destroy', [$type, $row]) }}" class="inline" onsubmit="return confirm('Xóa dòng này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-xs text-error">Xóa</button></form>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="9" class="text-center text-base-content/50 py-8">Chưa có dữ liệu.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
@endif
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

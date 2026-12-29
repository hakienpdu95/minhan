@extends('layouts.backend')
@section('title', 'Nhu cầu tuyển dụng')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\RecruitmentDemandStatus as Status;
    $canManage  = $editable && auth()->user()->can('demand.manage');
    $canConfirm = $editable && auth()->user()->can('demand.confirm');
    $number     = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Nhu cầu tuyển dụng</h1>
        <p class="text-sm text-base-content/50 mt-0.5">{{ $reviews ? 'Thẩm định nhu cầu do các tổ chức trong địa bàn của bạn khai báo.' : 'Số người tổ chức của bạn cần tuyển trong kỳ, theo nghề và xã nơi làm việc.' }}</p>
    </div>
    @if ($period)
    <form method="GET" class="flex flex-wrap items-end gap-2">
        @if ($canManage)<a href="{{ route('backend.data-imports.demands.index', ['period' => $period->id]) }}" class="btn btn-outline btn-sm">Nạp từ CSV</a>@endif
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trạng thái</span>
            <select name="status" class="select select-bordered select-sm" onchange="this.form.submit()">
                <option value="">Tất cả</option>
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
@if (! $editable)
<div class="alert py-2 px-4 mb-4 text-sm">Kỳ {{ $period->code }} đang ở trạng thái "{{ $period->status->label() }}" nên chỉ xem được.</div>
@endif

@if ($canManage)
@php
    // Form thêm và form sửa dùng chung ô nhập; khi sửa thì nghề và xã cố định.
    $value = function (string $field) use ($editing) {
        $stored = $editing?->{$field};

        return old($field, match (true) { $stored instanceof BackedEnum => $stored->value, $stored instanceof DateTimeInterface => $stored->format('Y-m-d'), default => $stored });
    };
@endphp
<form method="POST" action="{{ $editing ? route('backend.recruitment-demands.update', $editing) : route('backend.recruitment-demands.store') }}" class="card bg-base-100 shadow-sm border border-base-200 mb-5"
      x-data="demandForm(@js(route('backend.recruitment-demands.hints')))">
    @csrf
    <input type="hidden" name="has_competencies" value="1">
    @if ($editing) @method('PUT') @else <input type="hidden" name="period_id" value="{{ $period->id }}"> @endif
    <div class="card-body p-4 grid gap-3 items-end md:grid-cols-6">
        @if ($editing)
        <p class="md:col-span-5 text-sm">Đang sửa: <b>{{ $editing->jobCategory->code }} – {{ $editing->jobCategory->name }}</b>, {{ $editing->ward->name }}</p>
        @else
        @if ($organizations)
        <label class="flex flex-col md:col-span-6"><span class="label-text text-xs font-medium mb-1">Tổ chức</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn tổ chức</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
        <div class="flex flex-col min-w-0 md:col-span-3"><label for="job_category_id" class="label-text text-xs font-medium mb-1">Nghề cần tuyển</label>
            <select id="job_category_id" name="job_category_id" @change="suggest($event.target.value)" class="select select-bordered select-sm w-full ts-init">
                <option value="">Chọn nghề</option>
                @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
            </select></div>
        <div class="flex flex-col min-w-0 md:col-span-2"><label for="ward_code" class="label-text text-xs font-medium mb-1">Xã nơi làm việc</label>
            <select id="ward_code" name="ward_code" class="select select-bordered select-sm w-full ts-init">
                <option value="">Chọn xã</option>
                @foreach ($wards as $ward)<option value="{{ $ward->ward_code }}" @selected(old('ward_code') === $ward->ward_code)>{{ $ward->name }}</option>@endforeach
            </select></div>
        @endif
        <label class="flex flex-col "><span class="label-text text-xs font-medium mb-1">Số lượng</span>
            <input type="number" name="quantity" value="{{ $value('quantity') }}" min="1" max="999999" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col "><span class="label-text text-xs font-medium mb-1">Lương từ (đồng/tháng)</span>
            <input type="number" name="salary_min" value="{{ $value('salary_min') }}" min="1000000" max="1000000000" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col "><span class="label-text text-xs font-medium mb-1">Lương đến (đồng/tháng)</span>
            <input type="number" name="salary_max" value="{{ $value('salary_max') }}" min="1000000" max="1000000000" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col "><span class="label-text text-xs font-medium mb-1">Cần người trước ngày</span>
            <input type="date" name="needed_by" value="{{ $value('needed_by') }}" min="{{ $period->starts_on->format('Y-m-d') }}" class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Trình độ tối thiểu</span>
            <select id="min_qualification_level" name="min_qualification_level" class="select select-bordered select-sm w-full"><option value="">Không yêu cầu</option>
                @foreach (\App\Enums\QualificationLevel::cases() as $level)<option value="{{ $level->value }}" @selected($value('min_qualification_level') === $level->value)>{{ $level->label() }}</option>@endforeach
            </select></label>
        <div class="flex flex-col min-w-0 md:col-span-6"><label for="competency_ids" class="label-text text-xs font-medium mb-1">Năng lực yêu cầu (theo khung năng lực)</label>
            <select id="competency_ids" name="competency_ids[]" multiple class="select select-bordered select-sm w-full ts-init" data-ts-placeholder="Chọn năng lực">
                @foreach ($competencies as $competency)<option value="{{ $competency->id }}" @selected(in_array($competency->id, (array) old('competency_ids', $editing?->competencies->modelKeys() ?? []), true))>{{ $competency->code }} – {{ $competency->name }}</option>@endforeach
            </select></div>
        <div class="md:col-span-6 text-xs text-base-content/60" x-show="tasks.length" x-cloak>Nhiệm vụ của nghề theo hồ sơ vị trí:
            <ul class="list-disc list-inside"><template x-for="task in tasks" :key="task"><li x-text="task"></li></template></ul></div>
        <label class="flex flex-col md:col-span-5"><span class="label-text text-xs font-medium mb-1">Yêu cầu kỹ năng khác</span>
            <input type="text" name="required_skills" value="{{ $value('required_skills') }}" maxlength="500" placeholder="VD: vận hành máy CNC, đọc bản vẽ kỹ thuật" class="input input-bordered input-sm w-full"></label>
        <div class="flex gap-2 justify-end">
            @if ($editing)<a href="{{ route('backend.recruitment-demands.index', ['period' => $period->id]) }}" class="btn btn-ghost btn-sm">Hủy</a>@endif
            <button class="btn btn-primary btn-sm">{{ $editing ? 'Lưu' : 'Thêm' }}</button>
        </div>
    </div>
</form>
@endif

<div class="flex flex-wrap items-center justify-between gap-3 mb-3">
    <p class="text-sm text-base-content/60">
        Dự kiến <b>{{ $number($totals[Status::Planned->value] ?? 0) }}</b> · Đã xác nhận <b>{{ $number($totals[Status::Confirmed->value] ?? 0) }}</b> người
    </p>
    @if ($canConfirm)
    <form id="confirm-form" method="POST" action="{{ route('backend.recruitment-demands.confirm') }}" class="flex items-center gap-3"
          onsubmit="return confirm('Xác nhận các dòng đã chọn?')">@csrf
        <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="checkbox" class="checkbox checkbox-xs"
            onchange="document.querySelectorAll('[name=\'ids[]\']').forEach(box => box.checked = this.checked)"> Chọn tất cả trong trang</label>
        <button class="btn btn-success btn-sm">Xác nhận dòng đã chọn</button>
    </form>
    @endif
</div>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr>@if ($canConfirm)<th></th>@endif @if ($reviews)<th>Tổ chức</th>@endif<th>Nghề</th><th>Xã, phường</th><th>Số lượng</th><th>Yêu cầu</th><th>Trạng thái</th><th>Nguồn</th><th></th></tr></thead>
        <tbody>
            @forelse ($demands as $demand)
            <tr>
                @if ($canConfirm)<td>@if ($demand->status === Status::Planned && $demand->entered_by !== auth()->id())<input type="checkbox" name="ids[]" value="{{ $demand->id }}" form="confirm-form" aria-label="Chọn dòng" class="checkbox checkbox-xs">@endif</td>@endif
                @if ($reviews)<td>{{ $demand->organization->name }}</td>@endif
                <td>{{ $demand->jobCategory->code }} – {{ $demand->jobCategory->name }}</td>
                <td>{{ $demand->ward->name }}</td>
                <td>{{ $number($demand->quantity) }}</td>
                <td class="text-xs min-w-48">
                    @if ($demand->salary_min || $demand->salary_max)<p>Lương {{ $demand->salary_min ? 'từ ' . $number($demand->salary_min) : '' }} {{ $demand->salary_max ? 'đến ' . $number($demand->salary_max) : '' }} đ/tháng</p>@endif
                    @if ($demand->needed_by)<p>Cần trước {{ $demand->needed_by->format('d/m/Y') }}</p>@endif
                    @if ($demand->min_qualification_level)<p>Trình độ: {{ $demand->min_qualification_level->label() }}</p>@endif
                    @if ($demand->required_skills)<p>Kỹ năng khác: {{ $demand->required_skills }}</p>@endif
                    @if ($demand->competencies->isNotEmpty())<p>Năng lực: {{ $demand->competencies->map(fn ($c) => $c->name . ($c->pivot->min_level ? " (từ M{$c->pivot->min_level})" : ''))->join('; ') }}</p>@endif
                </td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $demand->status->badgeClass() }}">{{ $demand->status->label() }}</span>
                    @if ($canConfirm && $demand->status === Status::Planned && $demand->entered_by === auth()->id())<p class="text-xs text-base-content/50 mt-1">Bạn nhập, cần người khác xác nhận</p>@endif
                    @if ($demand->confirmed_at)<p class="text-xs text-base-content/50 mt-1">{{ $demand->confirmer?->name }} · {{ $demand->confirmed_at->format('d/m/Y') }}</p>@endif</td>
                <td class="text-xs">{{ $demand->dataSource->name }}</td>
                <td class="text-right whitespace-nowrap">
                    @if ($canConfirm && $demand->status !== Status::Planned)
                    <form method="POST" action="{{ route('backend.recruitment-demands.reopen', $demand) }}" class="inline">@csrf<button class="btn btn-ghost btn-xs">Đưa về dự kiến</button></form>
                    @endif
                    @if ($canManage && $demand->status === Status::Planned)
                    <a href="{{ route('backend.recruitment-demands.index', ['period' => $period->id, 'edit' => $demand->id]) }}" class="btn btn-ghost btn-xs">Sửa</a>
                    @endif
                    @if ($canManage && ($demand->status === Status::Planned || ($canConfirm && $demand->status === Status::Confirmed)))
                    <form method="POST" action="{{ route('backend.recruitment-demands.cancel', $demand) }}" class="inline" onsubmit="return confirm('Hủy nhu cầu này?')">@csrf<button class="btn btn-ghost btn-xs text-error">Hủy</button></form>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="9" class="text-center text-base-content/50 py-8">Chưa có nhu cầu nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $demands->links() }}</div>
@endif
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
<script>
    // Gợi ý theo nghề: chỉ điền ô đang trống hoặc đang giữ gợi ý trước, không đè lựa chọn của người nhập.
    function demandForm(url) {
        return {
            tasks: [], last: { qualification: '', competencies: '' },
            async suggest(job) {
                this.tasks = [];
                if (!job) return;
                const response = await fetch(url + '?job=' + job, { headers: { Accept: 'application/json' } });
                if (!response.ok || document.getElementById('job_category_id').value !== job) return;
                const hint = await response.json(), level = document.getElementById('min_qualification_level');
                const picker = document.getElementById('competency_ids').tomselect, chosen = [...picker.items].sort().join();
                if (level.value === this.last.qualification) level.value = this.last.qualification = hint.qualification ?? '';
                if (chosen === '' || chosen === this.last.competencies) {
                    picker.setValue(hint.competencies.map(c => c.id));
                    this.last.competencies = [...picker.items].sort().join();
                }
                this.tasks = hint.tasks;
            },
        };
    }
</script>
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

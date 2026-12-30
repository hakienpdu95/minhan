@extends('layouts.backend')
@section('title', $demand ? 'Sửa nhu cầu tuyển dụng' : 'Thêm nhu cầu tuyển dụng')

@section('crumb', $demand ? $demand->jobCategory->name : 'Thêm nhu cầu')

@section('content')
@include('backend.partials.data-process')
@php
    $value = function (string $field) use ($demand) {
        $stored = $demand?->{$field};

        return old($field, match (true) { $stored instanceof BackedEnum => $stored->value, $stored instanceof DateTimeInterface => $stored->format('Y-m-d'), default => $stored });
    };
    $field = fn (string $name) => 'input input-bordered input-sm w-full' . ($errors->has($name) ? ' input-error' : '');
    $must  = new \Illuminate\Support\HtmlString('<span class="text-error" aria-hidden="true">*</span>');
@endphp
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">{{ $demand ? 'Sửa: ' . $demand->jobCategory->name : 'Thêm nhu cầu tuyển dụng' }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">@if ($demand){{ $demand->organization->name }}, làm việc tại {{ $demand->ward->fullName() }}. Muốn đổi nghề hoặc nơi làm việc thì hủy nhu cầu này và thêm nhu cầu khác.@else Mỗi nghề ở mỗi xã khai một lần trong kỳ. Ghi vào {{ $period?->name }}.@endif</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <div><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @if ($existing)<a href="{{ route('backend.recruitment-demands.show', $existing) }}" class="link font-medium">Mở nhu cầu đã có</a>@endif</div>
</div>
@endif

@if (! $demand && $period?->status !== \App\Enums\ReportingPeriodStatus::Draft)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Kỳ này không nhận số liệu. Hãy chọn một kỳ đang nhập ở phía trên.</p>
@else
<form method="POST" autocomplete="off" class="card bg-base-100 border border-base-200 max-w-4xl divide-y divide-base-200"
      action="{{ $demand ? route('backend.recruitment-demands.update', $demand) : route('backend.recruitment-demands.store') }}" x-data="demandForm(@js(route('backend.recruitment-demands.hints')))">
    @csrf
    <input type="hidden" name="has_competencies" value="1">
    @if ($demand) @method('PUT') @else
    <input type="hidden" name="period_id" value="{{ $period->id }}">
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Nghề và nơi làm việc</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Nghề và nơi làm việc</h2>
        <div class="grid gap-4 grid-cols-1">
            @if ($organizations)
            <div class="flex flex-col min-w-0"><label for="organization_id" class="text-xs font-medium mb-1">Tổ chức cần tuyển {{ $must }}</label>
                <select id="organization_id" name="organization_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn tổ chức</option>
                    @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
                </select></div>
            @endif
            <div class="flex flex-col min-w-0"><label for="job_category_id" class="text-xs font-medium mb-1">Nghề cần tuyển {{ $must }}</label>
                <select id="job_category_id" name="job_category_id" @change="suggest($event.target.value)" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Gõ mã hoặc tên nghề</option>
                    @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
                </select></div>
            <x-address-picker compact required instance-id="work" province-label="Tỉnh, thành phố nơi làm việc" ward-label="Xã, phường nơi làm việc"
                :province-value="(string) old('province_code', config('reporting.province_code'))" :ward-value="old('ward_code')" />
        </div>
    </fieldset>
    @endif
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Số lượng, thời điểm và lương</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Số lượng, thời điểm và lương</h2>
        <div class="grid gap-4 grid-cols-1 sm:grid-cols-2">
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Số người cần tuyển {{ $must }}</span>
                <input type="number" name="quantity" value="{{ $value('quantity') }}" min="1" max="999999" required class="{{ $field('quantity') }}"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Cần người trước ngày</span>
                <input name="needed_by" value="{{ $value('needed_by') }}" placeholder="Để trống nếu chưa xác định" class="{{ $field('needed_by') }} fp-init"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Lương từ (đồng/tháng)</span>
                <input type="number" name="salary_min" value="{{ $value('salary_min') }}" min="1000000" max="1000000000" placeholder="Ví dụ 8000000" class="{{ $field('salary_min') }}"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Lương đến (đồng/tháng)</span>
                <input type="number" name="salary_max" value="{{ $value('salary_max') }}" min="1000000" max="1000000000" placeholder="Ví dụ 12000000" class="{{ $field('salary_max') }}"></label>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Yêu cầu với người được tuyển</legend>
        <h2 class="font-semibold mb-1" aria-hidden="true">Yêu cầu với người được tuyển</h2>
        @unless ($demand)<p class="text-xs text-base-content/70 mb-3">Chọn nghề xong, trình độ và năng lực được điền sẵn nếu nghề đã có hồ sơ vị trí. Bạn sửa lại được.</p>@endunless
        <div class="grid gap-4 grid-cols-1">
            <div class="flex flex-col min-w-0"><label for="min_qualification_level" class="text-xs font-medium mb-1">Trình độ tối thiểu</label>
                <select id="min_qualification_level" name="min_qualification_level" class="select select-bordered select-sm w-full ts-init"><option value="">Không yêu cầu</option>
                    @foreach (\App\Enums\QualificationLevel::cases() as $level)<option value="{{ $level->value }}" @selected($value('min_qualification_level') === $level->value)>{{ $level->label() }}</option>@endforeach
                </select></div>
            <div class="flex flex-col min-w-0"><label for="competency_ids" class="text-xs font-medium mb-1">Năng lực (theo khung năng lực)</label>
                <select id="competency_ids" name="competency_ids[]" multiple class="select select-bordered select-sm w-full ts-init" data-ts-placeholder="Chọn năng lực">
                    @foreach ($competencies as $competency)<option value="{{ $competency->id }}" @selected(in_array($competency->id, (array) old('competency_ids', $demand?->competencies->modelKeys() ?? []), true))>{{ $competency->code }} – {{ $competency->name }}</option>@endforeach
                </select></div>
            <div class="text-xs text-base-content/70" x-show="tasks.length" x-cloak>Nhiệm vụ của nghề theo hồ sơ vị trí:
                <ul class="list-disc pl-4"><template x-for="task in tasks" :key="task"><li x-text="task"></li></template></ul></div>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Kỹ năng khác</span>
                <input type="text" name="required_skills" value="{{ $value('required_skills') }}" maxlength="500" placeholder="Ví dụ: vận hành máy CNC, đọc bản vẽ kỹ thuật" class="{{ $field('required_skills') }}"></label>
        </div>
    </fieldset>
    <div class="flex flex-wrap justify-end gap-2 p-4">
        <a href="{{ $demand ? route('backend.recruitment-demands.show', $demand) : route('backend.recruitment-demands.index', ['period' => $period->id]) }}" class="btn btn-ghost btn-sm">Hủy</a>
        @unless ($demand)<button name="next" value="another" class="btn btn-outline btn-sm">Lưu và thêm nghề khác</button>@endunless
        <button class="btn btn-primary btn-sm">Lưu nhu cầu</button>
    </div>
</form>
@endif
@endsection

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
                if (level.value === this.last.qualification) level.tomselect.setValue(this.last.qualification = hint.qualification ?? '');
                if (chosen === '' || chosen === this.last.competencies) {
                    picker.setValue(hint.competencies.map(c => c.id));
                    this.last.competencies = [...picker.items].sort().join();
                }
                this.tasks = hint.tasks;
            },
        };
    }
</script>
@endpush

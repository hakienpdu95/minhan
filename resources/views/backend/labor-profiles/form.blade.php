@extends('layouts.backend')
@section('title', $profile->exists ? 'Sửa hồ sơ lao động' : 'Nhập hồ sơ lao động')

@section('content')
@php
    $employed = \App\Enums\EmploymentStatus::Employed->value;
    $official = old('is_grassroots_official', $profile->exists && $profile->is_grassroots_official !== null ? (string) (int) $profile->is_grassroots_official : '');
    $value    = function (string $field) use ($profile) {
        $stored = $profile->exists ? $profile->{$field} : null;

        return (string) old($field, $stored instanceof BackedEnum ? $stored->value : (is_bool($stored) ? (int) $stored : $stored));
    };
    $majorUrl = route('backend.api.academic-majors.options');
    $certified = array_column(\App\Enums\EducationLevel::cases(), 'value');
@endphp
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">{{ $profile->exists ? 'Sửa: ' . $profile->person->full_name : 'Nhập hồ sơ lao động' }}</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Người lao động phải có phiếu đồng ý còn hiệu lực. Chỉ nhập được vào kỳ đang ở trạng thái nháp.</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<form method="POST" autocomplete="off" class="card bg-base-100 shadow-sm border border-base-200 max-w-3xl"
      action="{{ $profile->exists ? route('backend.labor-profiles.update', $profile) : route('backend.labor-profiles.store') }}"
      x-data="{ status: @js(old('employment_status', $profile->exists ? $profile->employment_status?->value : '') ?? ''), level: @js($value('qualification_level')), wants: @js($value('wants_training')),
                get hasDegree() { return @js($certified).includes(this.level) },
                changeLevel() { const major = document.getElementById('academic_major_id').tomselect; major?.clear(true); major?.clearOptions(); },
                get hasJob() { return ['employed', 'unemployed'].includes(this.status) } }">
    @csrf
    @if ($profile->exists) @method('PUT') @endif
    <div class="card-body p-4">
        <div class="grid gap-3 md:grid-cols-2">
            @unless ($profile->exists)
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Số định danh cá nhân</span>
                <input name="national_id" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12" title="12 chữ số" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
                <select name="period_id" required class="select select-bordered select-sm w-full">
                    <option value="">Chọn kỳ</option>
                    @foreach ($periods as $period)<option value="{{ $period->id }}" @selected(old('period_id') === $period->id)>{{ $period->code }} – {{ $period->name }}</option>@endforeach
                </select></label>
            @endunless
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Năm sinh</span>
                <input type="number" name="birth_year" value="{{ old('birth_year', $profile->exists ? $profile->birth_year : '') }}" min="1900" max="{{ now()->year }}" class="input input-bordered input-sm w-full"></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Tình trạng việc làm</span>
                <select name="employment_status" x-model="status" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\EmploymentStatus::cases() as $status)<option value="{{ $status->value }}">{{ $status->label() }}</option>@endforeach
                </select></label>
            <label class="flex flex-col" x-show="status === @js($employed)"><span class="label-text text-xs font-medium mb-1">Tính chất công việc</span>
                <select name="formality" :disabled="status !== @js($employed)" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\EmploymentFormality::cases() as $formality)<option value="{{ $formality->value }}" @selected(old('formality', $profile->exists ? $profile->formality?->value : null) === $formality->value)>{{ $formality->label() }}</option>@endforeach
                </select></label>
            <div class="flex flex-col" x-show="hasJob"><label for="job_category_id" class="label-text text-xs font-medium mb-1" x-text="status === @js($employed) ? 'Nghề đang làm' : 'Nghề đang tìm'"></label>
                <select id="job_category_id" name="job_category_id" :disabled="!hasJob" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id', $profile->exists ? $profile->job_category_id : null) === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
                </select></div>
            <div class="flex flex-col"><label for="ward_code" class="label-text text-xs font-medium mb-1">Xã/phường nơi ở</label>
                <select id="ward_code" name="ward_code" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach ($wards as $ward)<option value="{{ $ward->ward_code }}" @selected(old('ward_code', $profile->exists ? $profile->ward_code : null) === $ward->ward_code)>{{ $ward->name }}</option>@endforeach
                </select></div>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Trình độ chuyên môn cao nhất</span>
                <select name="qualification_level" x-model="level" @change="changeLevel()" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\QualificationLevel::cases() as $item)<option value="{{ $item->value }}" @selected($value('qualification_level') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select></label>
            <div class="flex flex-col" x-show="hasDegree"><label for="academic_major_id" class="label-text text-xs font-medium mb-1">Ngành, nghề ghi trên bằng cấp</label>
                <select id="academic_major_id" name="academic_major_id" :disabled="!hasDegree" class="select select-bordered select-sm w-full"
                        data-ts-remote-url="{{ $majorUrl }}?level={{ $value('qualification_level') }}" :data-ts-remote-url="@js($majorUrl) + '?level=' + level">
                    <option value="">Gõ mã hoặc tên ngành</option>
                    @if ($major = $majors[$value('academic_major_id')] ?? null)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
                </select></div>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỹ năng số (tự khai)</span>
                <select name="digital_skill_level" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\DigitalSkillLevel::cases() as $item)<option value="{{ $item->value }}" @selected($value('digital_skill_level') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Bảo hiểm xã hội</span>
                <select name="social_insurance" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\SocialInsurance::cases() as $item)<option value="{{ $item->value }}" @selected($value('social_insurance') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Nhu cầu học nghề</span>
                <select name="wants_training" x-model="wants" class="select select-bordered select-sm w-full">
                    <option value="">Chưa có thông tin</option><option value="1">Có</option><option value="0">Không</option>
                </select></label>
            <div class="flex flex-col" x-show="wants === '1'"><label for="training_major_id" class="label-text text-xs font-medium mb-1">Nghề muốn học</label>
                <select id="training_major_id" name="training_major_id" :disabled="wants !== '1'" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ $majorUrl }}?level=vocational">
                    <option value="">Gõ mã hoặc tên nghề</option>
                    @if ($major = $majors[$value('training_major_id')] ?? null)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
                </select></div>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Cán bộ cơ sở</span>
                <select name="is_grassroots_official" class="select select-bordered select-sm w-full">
                    @foreach (['' => 'Chưa có thông tin', '1' => 'Có', '0' => 'Không'] as $value => $label)<option value="{{ $value }}" @selected($official === (string) $value)>{{ $label }}</option>@endforeach
                </select></label>
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Khuyết tật (cần đồng ý riêng)</span>
                <select name="is_disabled" class="select select-bordered select-sm w-full">
                    @if ($profile->exists)<option value="keep">Giữ nguyên giá trị đang lưu</option>@endif
                    <option value="unknown">{{ $profile->exists ? 'Xóa thông tin' : 'Chưa có thông tin' }}</option>
                    <option value="1">Có</option><option value="0">Không</option>
                </select></label>
        </div>
        <div class="flex justify-end gap-2 mt-3">
            <a href="{{ $profile->exists ? route('backend.labor-profiles.show', $profile) : route('backend.labor-profiles.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button class="btn btn-primary btn-sm">Lưu hồ sơ</button>
        </div>
    </div>
</form>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite(['resources/js/modules/tom-select.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush

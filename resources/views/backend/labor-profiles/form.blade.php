@extends('layouts.backend')
@section('title', $profile->exists ? 'Sửa hồ sơ lao động' : 'Nhập hồ sơ lao động')

@section('crumb', $profile->exists ? $profile->person->full_name : 'Nhập hồ sơ')

@section('content')
@include('backend.partials.data-process')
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
    <h1 class="text-2xl font-bold text-base-content">{{ $profile->exists ? 'Sửa: ' . $profile->person->full_name : ($consent ? 'Nhập hồ sơ: ' . $consent->person->full_name : 'Nhập hồ sơ lao động') }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">@if ($profile->exists){{ $overview->sentence() }}@elseif ($consent)Theo phiếu đồng ý {{ $consent->proof_reference }}, số định danh {{ $consent->person->identifiers->first()?->masked() }}. Ghi vào {{ $period?->name }}.@else Người lao động phải có phiếu đồng ý còn hiệu lực. Ghi vào {{ $period?->name }}.@endif</p>
</div>

@if ($profile->exists)@include('backend.labor-profiles._missing')@endif

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if (! $profile->exists && $period?->status !== \App\Enums\ReportingPeriodStatus::Draft)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Kỳ này không nhận số liệu. Hãy chọn một kỳ đang nhập ở phía trên.</p>
@else
<form method="POST" autocomplete="off" class="card bg-base-100 border border-base-200 max-w-4xl divide-y divide-base-200"
      action="{{ $profile->exists ? route('backend.labor-profiles.update', $profile) : route('backend.labor-profiles.store') }}"
      x-data="{ status: @js(old('employment_status', $profile->exists ? $profile->employment_status?->value : '') ?? ''), level: @js($value('qualification_level')), wants: @js($value('wants_training')),
                get unCertified() { return @js(['untrained', 'trained_uncertified']).includes(this.level) },
                get hasDegree() { return @js($certified).includes(this.level) },
                changeLevel() { const major = document.getElementById('academic_major_id').tomselect; major?.clear(true); major?.clearOptions(); },
                get hasJob() { return ['employed', 'unemployed'].includes(this.status) } }">
    @csrf
    @if ($profile->exists) @method('PUT') @endif
    @unless ($profile->exists)
    <input type="hidden" name="period_id" value="{{ $period->id }}">
    @if ($consent)<input type="hidden" name="consent_id" value="{{ $consent->id }}">
    @else
    <div class="p-5 grid gap-4 md:grid-cols-2">
            <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Số định danh cá nhân</span>
                <input name="national_id" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12" title="12 chữ số" class="input input-bordered input-sm w-full"></label>
    </div>
    @endif
    @endunless
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Việc làm</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Việc làm</h2>
        <div class="grid gap-4 grid-cols-1 md:grid-cols-2">
            <div class="flex flex-col"><label for="employment_status" class="text-xs font-medium mb-1">Tình trạng việc làm</label>
                <select id="employment_status" name="employment_status" x-model="status" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\EmploymentStatus::cases() as $status)<option value="{{ $status->value }}" @selected($value('employment_status') === $status->value)>{{ $status->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('employment_status'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col" x-show="hasJob"><label for="job_category_id" class="text-xs font-medium mb-1" x-text="status === @js($employed) ? 'Nghề đang làm' : 'Nghề đang tìm'"></label>
                <select id="job_category_id" name="job_category_id" :disabled="!hasJob" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id', $profile->exists ? $profile->job_category_id : null) === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
                </select>@if ($was = $overview?->before('job_category_id'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col" x-show="status === @js($employed)"><label for="formality" class="text-xs font-medium mb-1">Tính chất công việc</label>
                <select id="formality" name="formality" :disabled="status !== @js($employed)" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\EmploymentFormality::cases() as $formality)<option value="{{ $formality->value }}" @selected(old('formality', $profile->exists ? $profile->formality?->value : null) === $formality->value)>{{ $formality->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('formality'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col"><label for="social_insurance" class="text-xs font-medium mb-1">Bảo hiểm xã hội</label>
                <select id="social_insurance" name="social_insurance" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\SocialInsurance::cases() as $item)<option value="{{ $item->value }}" @selected($value('social_insurance') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('social_insurance'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Trình độ và nhu cầu học</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Trình độ và nhu cầu học</h2>
        <div class="grid gap-4 grid-cols-1 md:grid-cols-2">
            <div class="flex flex-col"><label for="qualification_level" class="text-xs font-medium mb-1">Trình độ chuyên môn cao nhất</label>
                <select id="qualification_level" name="qualification_level" x-model="level" @change="changeLevel()" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\QualificationLevel::cases() as $item)<option value="{{ $item->value }}" @selected($value('qualification_level') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('qualification_level'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col" x-show="hasDegree"><label for="academic_major_id" class="text-xs font-medium mb-1">Ngành ghi trên bằng cấp</label>
                <select id="academic_major_id" name="academic_major_id" :disabled="!hasDegree" class="select select-bordered select-sm w-full"
                        data-ts-remote-url="{{ $majorUrl }}?level={{ $value('qualification_level') }}" :data-ts-remote-url="@js($majorUrl) + '?level=' + level">
                    <option value="">Gõ mã hoặc tên ngành</option>
                    @if ($major = $majors[$value('academic_major_id')] ?? null)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
                </select>@if ($was = $overview?->before('academic_major_id'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col" x-show="unCertified"><label for="is_skilled_uncertified" class="text-xs font-medium mb-1">Có tay nghề dù không có bằng cấp</label>
                <select id="is_skilled_uncertified" name="is_skilled_uncertified" :disabled="!unCertified" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>@foreach (['1' => 'Có', '0' => 'Không'] as $key => $label)<option value="{{ $key }}" @selected($value('is_skilled_uncertified') === (string) $key)>{{ $label }}</option>@endforeach
                </select>@if ($was = $overview?->before('is_skilled_uncertified'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Số năm làm nghề, tính tới cuối kỳ</span>
                <input type="number" name="trade_experience_years" value="{{ $value('trade_experience_years') }}" min="0" max="70" class="input input-bordered input-sm w-full">@if (($was = $overview?->before('trade_experience_years')) !== null)<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</label>
            <div class="flex flex-col"><label for="digital_skill_level" class="text-xs font-medium mb-1">Kỹ năng số (tự khai)</label>
                <select id="digital_skill_level" name="digital_skill_level" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @foreach (\App\Enums\DigitalSkillLevel::cases() as $item)<option value="{{ $item->value }}" @selected($value('digital_skill_level') === $item->value)>{{ $item->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('digital_skill_level'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col"><label for="wants_training" class="text-xs font-medium mb-1">Nhu cầu học nghề</label>
                <select id="wants_training" name="wants_training" x-model="wants" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>@foreach (['1' => 'Có', '0' => 'Không'] as $key => $label)<option value="{{ $key }}" @selected($value('wants_training') === (string) $key)>{{ $label }}</option>@endforeach
                </select>@if ($was = $overview?->before('wants_training'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col" x-show="wants === '1'"><label for="training_major_id" class="text-xs font-medium mb-1">Nghề muốn học</label>
                <select id="training_major_id" name="training_major_id" :disabled="wants !== '1'" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ $majorUrl }}?level=vocational">
                    <option value="">Gõ mã hoặc tên nghề</option>
                    @if ($major = $majors[$value('training_major_id')] ?? null)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
                </select>@if ($was = $overview?->before('training_major_id'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Cá nhân</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Cá nhân</h2>
        <div class="grid gap-4 grid-cols-1 md:grid-cols-2">
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Năm sinh</span>
                <input type="number" name="birth_year" value="{{ old('birth_year', $profile->exists ? $profile->birth_year : '') }}" min="1900" max="{{ now()->year }}" class="input input-bordered input-sm w-full">@if ($was = $overview?->before('birth_year'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</label>
            <div class="flex flex-col"><label for="gender" class="text-xs font-medium mb-1">Giới tính</label>
                <select id="gender" name="gender" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa có thông tin</option>
                    @php($gender = (string) old('gender', ($profile->exists ? $profile->person->gender : $consent?->person->gender)?->value))
                    @foreach (\App\Enums\Gender::cases() as $item)<option value="{{ $item->value }}" @selected($gender === $item->value)>{{ $item->label() }}</option>@endforeach
                </select>@if ($was = $overview?->before('gender'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="flex flex-col"><label for="is_grassroots_official" class="text-xs font-medium mb-1">Cán bộ cơ sở</label>
                <select id="is_grassroots_official" name="is_grassroots_official" class="select select-bordered select-sm w-full ts-init">
                    @foreach (['' => 'Chưa có thông tin', '1' => 'Có', '0' => 'Không'] as $key => $label)<option value="{{ $key }}" @selected($official === (string) $key)>{{ $label }}</option>@endforeach
                </select>@if ($was = $overview?->before('is_grassroots_official'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif</div>
            <div class="md:col-span-2 min-w-0">
                <x-address-picker compact instance-id="home" :only="$onlyWards" province-label="Tỉnh, thành phố nơi ở" ward-label="Xã, phường nơi ở"
                    :province-value="(string) old('province_code', $homeProvince)" :ward-value="$value('ward_code')" />
                @if ($was = $overview?->before('ward_code'))<span class="text-xs text-primary mt-1">Kỳ trước: {{ $was }}</span>@endif
            </div>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Dữ liệu nhạy cảm</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">Dữ liệu nhạy cảm</h2>
        <div class="grid gap-4 grid-cols-1 md:grid-cols-2">
            <div class="flex flex-col"><label for="is_disabled" class="text-xs font-medium mb-1">Khuyết tật (cần đồng ý riêng)</label>
                <select id="is_disabled" name="is_disabled" class="select select-bordered select-sm w-full ts-init">
                    @if ($profile->exists)<option value="keep">Giữ nguyên giá trị đang lưu</option>@endif
                    <option value="unknown">{{ $profile->exists ? 'Xóa thông tin' : 'Chưa có thông tin' }}</option>
                    <option value="1">Có</option><option value="0">Không</option>
                </select></div>
        </div>
    </fieldset>
        <div class="flex flex-wrap justify-end gap-2 p-4">
            <a href="{{ $profile->exists ? route('backend.labor-profiles.show', $profile) : route('backend.labor-profiles.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button class="btn btn-primary btn-sm">Lưu hồ sơ</button>
        </div>
</form>
@endif
@endsection

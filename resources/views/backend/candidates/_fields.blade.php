{{-- Các ô theo loại (biến Alpine "type"). Cần $jobs, $certificates; $majorGroups = cho chọn cả nhóm ngành. --}}
<label class="flex flex-col" x-show="type === 'education'"><span class="text-xs font-medium mb-1">Trình độ</span>
    <select name="education_level" :disabled="type !== 'education'" class="select select-bordered select-sm w-full"><option value="">Chọn</option>
        @foreach (\App\Enums\EducationLevel::cases() as $item)<option value="{{ $item->value }}" @selected(old('education_level') === $item->value)>{{ $item->label() }}</option>@endforeach
    </select></label>
<div class="flex flex-col min-w-0 sm:col-span-2" x-show="type === 'education'"><label for="academic_major_id" class="text-xs font-medium mb-1">{{ $majorGroups ?? false ? 'Ngành hoặc nhóm ngành (trống là ngành nào cũng được)' : 'Ngành ghi trên bằng' }}</label>
    <select id="academic_major_id" name="academic_major_id" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ route('backend.api.academic-majors.options', ['level' => 'any'] + ($majorGroups ?? false ? ['groups' => 1] : [])) }}">
        <option value="">Gõ mã hoặc tên ngành</option>
        @if (old('academic_major_id') && ($major = \App\Models\AcademicMajor::find(old('academic_major_id'))))<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
    </select></div>
<div class="flex flex-col min-w-0" x-show="type === 'certificate'"><label for="language_certificate_id" class="text-xs font-medium mb-1">Chứng chỉ ngoại ngữ</label>
    <select id="language_certificate_id" name="language_certificate_id" class="select select-bordered select-sm w-full ts-init"><option value="">Không phải ngoại ngữ</option>
        @foreach ($certificates as $item)<option value="{{ $item->id }}" @selected(old('language_certificate_id') === $item->id)>{{ $item->language }}: {{ $item->certificate_name }} ({{ $item->minimum_requirement }})</option>@endforeach
    </select></div>
<label class="flex flex-col sm:col-span-2" x-show="type === 'certificate' || type === 'other'"><span class="text-xs font-medium mb-1" x-text="type === 'other' ? 'Nội dung điều kiện' : 'Hoặc tên chứng chỉ khác'"></span>
    <input name="name" value="{{ old('name') }}" maxlength="255" :disabled="type !== 'certificate' && type !== 'other'" class="input input-bordered input-sm w-full"></label>
<div class="flex flex-col min-w-0 sm:col-span-2" x-show="type === 'experience'"><label for="job_category_id" class="text-xs font-medium mb-1">Nghề{{ $majorGroups ?? false ? ' (trống là nghề nào cũng được)' : '' }}</label>
    <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init"><option value="">Gõ mã hoặc tên nghề</option>
        @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
    </select></div>

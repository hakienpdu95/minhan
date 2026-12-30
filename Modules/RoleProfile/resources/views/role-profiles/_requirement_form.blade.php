{{-- Form thêm điều kiện của một loại ($type). Mức và điều kiện được thay thế chọn trong cùng một ô. --}}
@php
    $retry = old('type') === $type->value;
    $level = $retry ? (old('alternative_of_id') ?: old('level', 'mandatory')) : 'mandatory';
@endphp
<form method="POST" action="{{ route('backend.role-profiles.requirements.store', $roleProfile) }}" x-data="{ level: @js($level) }" class="grid gap-3 sm:grid-cols-4 items-end border border-base-300 rounded-box p-4 mt-3">
    @csrf
    <input type="hidden" name="type" value="{{ $type->value }}">
    @switch($type->value)
    @case('education')
    <div class="flex flex-col min-w-0"><label for="education_level" class="text-xs font-medium mb-1">Trình độ tối thiểu</label>
        <select id="education_level" name="education_level" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn</option>
            @foreach (\App\Enums\EducationLevel::cases() as $item)<option value="{{ $item->value }}" @selected(old('education_level') === $item->value)>{{ $item->label() }}</option>@endforeach
        </select></div>
    <div class="flex flex-col min-w-0 sm:col-span-3"><label for="academic_major_id" class="text-xs font-medium mb-1">Ngành hoặc nhóm ngành (trống là ngành nào cũng được)</label>
        <select id="academic_major_id" name="academic_major_id" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ route('backend.api.academic-majors.options', ['level' => 'any', 'groups' => 1]) }}"><option value="">Gõ mã hoặc tên ngành</option>
            @if (old('academic_major_id') && ($major = \App\Models\AcademicMajor::find(old('academic_major_id'))))<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
        </select></div>
    @break
    @case('certificate')
    <div class="flex flex-col min-w-0 sm:col-span-2"><label for="language_certificate_id" class="text-xs font-medium mb-1">Chứng chỉ ngoại ngữ</label>
        <select id="language_certificate_id" name="language_certificate_id" class="select select-bordered select-sm w-full ts-init"><option value="">Không phải ngoại ngữ</option>
            @foreach ($certificates as $item)<option value="{{ $item->id }}" @selected(old('language_certificate_id') === $item->id)>{{ $item->language }}: {{ $item->certificate_name }} ({{ $item->minimum_requirement }})</option>@endforeach
        </select></div>
    <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Hoặc tên chứng chỉ khác</span>
        <input name="name" value="{{ $retry ? old('name') : '' }}" maxlength="255" class="input input-bordered input-sm w-full"></label>
    @break
    @case('experience')
    <label class="flex flex-col"><span class="text-xs font-medium mb-1">Số tháng tối thiểu</span>
        <input type="number" name="min_months" value="{{ old('min_months') }}" min="1" max="600" required class="input input-bordered input-sm w-full"></label>
    <div class="flex flex-col min-w-0 sm:col-span-3"><label for="job_category_id" class="text-xs font-medium mb-1">Nghề (trống là nghề nào cũng được)</label>
        <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init"><option value="">Gõ mã hoặc tên nghề</option>
            @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected(old('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
        </select></div>
    @break
    @default
    <label class="flex flex-col sm:col-span-4"><span class="text-xs font-medium mb-1">Nội dung điều kiện</span>
        <input name="name" value="{{ $retry ? old('name') : '' }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
    @endswitch
    <div class="flex flex-col min-w-0"><label for="level-{{ $type->value }}" class="text-xs font-medium mb-1">Mức</label>
        <select id="level-{{ $type->value }}" x-model="level" class="select select-bordered select-sm w-full ts-init">
            <option value="mandatory" @selected($level === 'mandatory')>Bắt buộc</option><option value="preferred" @selected($level === 'preferred')>Ưu tiên</option>
            @foreach ($bases as $base)<option value="{{ $base->id }}" @selected($level === $base->id)>Thay cho: {{ $base->summary() }}</option>@endforeach
        </select>
        <input type="hidden" name="level" :value="['mandatory', 'preferred'].includes(level) ? level : 'equivalent'">
        <input type="hidden" name="alternative_of_id" :value="['mandatory', 'preferred'].includes(level) ? '' : level"></div>
    <label class="flex flex-col sm:col-span-2"><span class="text-xs font-medium mb-1">Căn cứ (mục, trang trong văn bản)</span>
        <input name="note" value="{{ $retry ? old('note') : '' }}" maxlength="500" class="input input-bordered input-sm w-full"></label>
    <div class="flex justify-end gap-2">
        <button type="button" class="btn btn-ghost btn-sm" @click="adding = ''">Hủy</button>
        <button class="btn btn-primary btn-sm">Thêm</button>
    </div>
</form>

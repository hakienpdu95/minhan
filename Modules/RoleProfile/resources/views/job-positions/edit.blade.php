@extends('layouts.backend')
@section('title', 'Vị trí việc làm — ' . $jobPosition->name)

@section('crumb', $jobPosition->name)

@section('content')
@php
    use Modules\CompetencyFramework\Enums\ProficiencyScale;
    use Modules\RoleProfile\Enums\JobPositionStatus;
    use Modules\RoleProfile\Enums\RoleProfileStatus;

    $inactive   = $jobPosition->status === JobPositionStatus::Inactive;
    $category   = $jobPosition->jobCategory;
    $openIssues = $profile?->issues->count() ?? 0;
    $newProfile = route('backend.role-profiles.create', ['job_position_id' => $jobPosition->id]);

    // Việc còn phải làm: nêu hậu quả nếu chưa làm và nơi để làm.
    $todo = array_filter([
        $inactive || $profile ? null : ['Chưa có hồ sơ vị trí', 'Chưa biết vị trí này làm gì và cần năng lực nào, nên chưa đánh giá được người giữ vị trí.', 'Tạo hồ sơ', $newProfile],
        $profile?->status === RoleProfileStatus::Draft ? ['Hồ sơ chưa ban hành', 'Hồ sơ ' . $profile->version . ' còn là bản nháp' . ($openIssues ? ", {$openIssues} điểm chưa rà soát" : '') . '. Khi giao đánh giá, hệ thống chỉ tự chọn hồ sơ đã ban hành.', 'Làm tiếp hồ sơ', route('backend.role-profiles.edit', $profile)] : null,
        $profile?->status === RoleProfileStatus::Retired && ! $inactive ? ['Hồ sơ đã thu hồi', 'Không còn phiên bản nào đang hiệu lực. Mở bản cũ để tạo phiên bản mới.', 'Mở hồ sơ cũ', route('backend.role-profiles.edit', $profile)] : null,
        $category ? null : ['Chưa gắn nghề quốc gia', 'Khi nhập nhu cầu tuyển dụng theo nghề, hệ thống chưa gợi ý được năng lực và nhiệm vụ từ vị trí này.', 'Chọn nghề', null],
    ]);
@endphp
<div x-data="{ editing: @js($errors->hasAny(['name', 'code', 'job_category_code', 'status'])), edit(id) { this.editing = true; this.$nextTick(() => { this.$refs.form.scrollIntoView({ block: 'center' }); const el = document.getElementById(id); (el?.tomselect ?? el)?.focus(); }); } }">
    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
        <div class="grow basis-72 min-w-0">
            <h1 class="text-2xl font-bold">{{ $jobPosition->name }}</h1>
            <p class="flex flex-wrap items-center gap-x-3 text-sm text-base-content/70 mt-1">
                <span class="badge badge-sm {{ $jobPosition->status->badgeClass() }}">{{ $jobPosition->status->label() }}</span>
                @if ($jobPosition->code)<span>Mã {{ $jobPosition->code }}</span>@endif
                <span>{{ $jobPosition->organization?->name ?? 'Dùng chung cho mọi tổ chức' }}</span>
                <span>{{ $holders ? "{$holders} người đang giữ" : 'Chưa có người giữ' }}</span>
            </p>
        </div>
        <div class="flex gap-1">
            <button type="button" class="btn btn-ghost btn-sm" x-show="!editing" @click="edit('name')">Sửa thông tin</button>
            <a href="{{ route('backend.job-positions.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        </div>
    </div>

    @if ($errors->any())
    <div role="alert" class="alert alert-error py-2 px-4 mb-4 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif

    <section x-show="editing" x-cloak x-ref="form" class="card bg-base-100 border border-base-200 mb-4" aria-label="Sửa thông tin vị trí"><div class="card-body p-4 sm:p-6 gap-4">
        <h2 class="font-semibold text-lg">Sửa thông tin vị trí</h2>
        <form method="POST" action="{{ route('backend.job-positions.update', $jobPosition) }}" novalidate data-job-position-form class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @csrf @method('PUT')
            <div class="form-control min-w-0 sm:col-span-2"><label for="name" class="text-xs font-medium mb-1">Tên vị trí</label>
                <input id="name" name="name" value="{{ old('name', $jobPosition->name) }}" maxlength="255" data-req="Nhập tên vị trí" class="input input-bordered input-sm w-full"></div>
            <div class="form-control min-w-0"><label for="code" class="text-xs font-medium mb-1">Mã vị trí trong tổ chức</label>
                <input id="code" name="code" value="{{ old('code', $jobPosition->code) }}" maxlength="50" data-val-maxlength="50" class="input input-bordered input-sm w-full"></div>
            <div class="form-control min-w-0 sm:col-span-2"><label for="ts-job_category_code" class="text-xs font-medium mb-1">Nghề trong danh mục quốc gia (không bắt buộc)</label>
                <select id="ts-job_category_code" name="job_category_code" class="select select-bordered select-sm w-full ts-init" data-ts-placeholder="Gõ tên hoặc mã nghề">
                    <option value="">Chưa gắn nghề</option>
                    @foreach ($jobCategories as $item)<option value="{{ $item->code }}" data-admin-level="{{ $item->administrativeSkillLevelSummary() }}" @selected(old('job_category_code', $category?->code) === $item->code)>{{ $item->code }} — {{ $item->name }}</option>@endforeach
                </select>
                <p id="job-category-hint" class="mt-1 text-xs text-base-content/70 hidden"></p></div>
            <div class="form-control min-w-0"><label for="ts-status" class="text-xs font-medium mb-1">Trạng thái</label>
                <select id="ts-status" name="status" class="select select-bordered select-sm w-full ts-init">
                    @foreach ($statuses as $status)<option value="{{ $status['value'] }}" @selected(old('status', $jobPosition->status->value) === $status['value'])>{{ $status['text'] }}</option>@endforeach
                </select>
                <p class="mt-1 text-xs text-base-content/70">Ngừng sử dụng: không gán cho người mới, không tạo hồ sơ mới. Dữ liệu cũ giữ nguyên.</p></div>
            <div class="sm:col-span-3 flex justify-end gap-2">
                <button type="button" class="btn btn-ghost btn-sm" @click="editing = false">Hủy</button>
                <button class="btn btn-primary btn-sm">Lưu thông tin</button>
            </div>
        </form>
        <div class="border-t border-base-200 pt-3 text-sm">
            @if ($inUse)
            <p class="text-base-content/70">Không xóa được vì đang có {{ $inUse }}. Không dùng nữa thì chuyển sang "Ngừng sử dụng".</p>
            @else
            <form method="POST" action="{{ route('backend.job-positions.destroy', $jobPosition) }}" onsubmit="return confirm('Xóa vị trí này? Chưa có hồ sơ hay người nào dùng nó.')">@csrf @method('DELETE')
                <button class="btn btn-ghost btn-sm text-error -ml-3">Xóa vị trí</button></form>
            @endif
        </div>
    </div></section>

    @if ($todo)
    <section class="card bg-base-100 border border-base-200 mb-4" aria-label="Việc cần làm"><div class="card-body p-4 sm:p-6 gap-0 text-sm">
        <h2 class="font-semibold text-lg mb-1">Việc cần làm</h2>
        <ul class="divide-y divide-base-200">
            @foreach ($todo as [$title, $why, $label, $url])
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3 last:pb-0">
                <div class="grow basis-60 min-w-0"><h3 class="font-medium">{{ $title }}</h3><p class="text-base-content/70">{{ $why }}</p></div>
                @php $style = 'btn btn-sm w-full sm:w-40 ' . ($loop->first ? 'btn-primary' : 'btn-outline'); @endphp
                @if ($url)<a href="{{ $url }}" class="{{ $style }}">{{ $label }}</a>
                @else<button type="button" class="{{ $style }}" @click="edit('ts-job_category_code')">{{ $label }}</button>@endif
            </li>
            @endforeach
        </ul>
    </div></section>
    @endif

    @if ($profile)
    <section class="card bg-base-100 border border-base-200" aria-label="Mô tả vị trí"><div class="card-body p-4 sm:p-6 gap-5 text-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="grow basis-60 min-w-0">
                <h2 class="font-semibold text-lg">Vị trí này làm gì</h2>
                <p class="text-base-content/70">Lấy từ hồ sơ {{ $profile->version }} ({{ mb_strtolower($profile->status->label()) }}){{ $jobPosition->isGlobal() && $profile->organization ? ' của ' . $profile->organization->name : '' }}.@if ($profile->source_reference) Nguồn: {{ $profile->source_reference }}.@endif</p>
            </div>
            <a href="{{ route('backend.role-profiles.edit', $profile) }}" class="btn btn-ghost btn-sm">Xem đủ hồ sơ</a>
        </div>
        @if ($profile->responsibility_scope)
        <div><h3 class="font-medium mb-1">Mục tiêu</h3><p class="max-w-prose whitespace-pre-line">{{ $profile->responsibility_scope }}</p></div>
        @endif
        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            <div class="min-w-0"><h3 class="font-medium mb-1">{{ $profile->tasks->isEmpty() ? 'Nhiệm vụ' : "{$profile->tasks->count()} nhiệm vụ" }}</h3>
                @if ($profile->tasks->isEmpty())<p class="text-base-content/70">Hồ sơ chưa có nhiệm vụ nào.</p>@else
                <ol class="list-decimal pl-5 space-y-1">@foreach ($profile->tasks as $task)<li class="break-words">{{ $task->name }}</li>@endforeach</ol>@endif</div>
            <div class="min-w-0"><h3 class="font-medium mb-1">{{ $profile->competencies->isEmpty() ? 'Năng lực cần có' : "{$profile->competencies->count()} năng lực cần có" }}</h3>
                @if ($profile->competencies->isEmpty())<p class="text-base-content/70">Hồ sơ chưa có năng lực nào.</p>@else
                <dl class="space-y-2">
                    @foreach ($profile->competencies->sortBy('competency.code', SORT_NATURAL)->groupBy(fn ($item) => "{$item->min_level} đến {$item->target_level}")->sortKeysDesc() as $levels => $items)
                    <div><dt class="text-base-content/70">Từ mức {{ ProficiencyScale::range($levels) }}</dt><dd>{{ $items->map(fn ($item) => $item->competency?->name ?? $item->competency_label)->implode(', ') }}</dd></div>
                    @endforeach
                </dl>@endif</div>
        </div>
        @if ($category)
        <div><h3 class="font-medium mb-1">Nghề trong danh mục quốc gia</h3><p>{{ $category->code }} — {{ $category->name }}</p>
            @if ($category->administrativeSkillLevelSummary())<p class="text-base-content/70">{{ $category->administrativeSkillLevelSummary() }}</p>@endif</div>
        @endif
    </div></section>
    @elseif ($category)
    <section class="card bg-base-100 border border-base-200" aria-label="Nghề"><div class="card-body p-4 sm:p-6 gap-1 text-sm">
        <h2 class="font-semibold text-lg">Nghề trong danh mục quốc gia</h2><p>{{ $category->code }} — {{ $category->name }}</p>
        @if ($category->administrativeSkillLevelSummary())<p class="text-base-content/70">{{ $category->administrativeSkillLevelSummary() }}</p>@endif
    </div></section>
    @endif

    @if ($others->isNotEmpty())
    <section class="card bg-base-100 border border-base-200 mt-4" aria-label="Hồ sơ khác"><div class="card-body p-4 sm:p-6 gap-0 text-sm">
        <h2 class="font-semibold text-lg mb-1">Hồ sơ khác của vị trí này</h2>
        <ul class="divide-y divide-base-200">
            @foreach ($others as $other)
            <li class="flex flex-wrap items-center gap-x-3 gap-y-1 py-2 last:pb-0"><a class="link font-medium" href="{{ route('backend.role-profiles.edit', $other) }}">{{ $other->version }}</a>
                <span class="badge badge-sm {{ $other->status->badgeClass() }}">{{ $other->status->label() }}</span>
                <span class="text-base-content/70">{{ implode(', ', array_filter([$jobPosition->isGlobal() ? $other->organization?->name : null, $other->effective_from ? 'từ ' . $other->effective_from->format('d/m/Y') : null, $other->effective_to ? 'đến ' . $other->effective_to->format('d/m/Y') : null])) }}</span></li>
            @endforeach
        </ul>
    </div></section>
    @endif
</div>
@endsection

@push('styles')
    @vite(['Modules/RoleProfile/resources/assets/sass/role-profile.scss'], 'build/backend')
@endpush

@push('scripts')
    @vite([
        'resources/js/modules/tom-select.js',
        'Modules/RoleProfile/resources/assets/js/role-profile.js',
    ], 'build/backend')
@endpush

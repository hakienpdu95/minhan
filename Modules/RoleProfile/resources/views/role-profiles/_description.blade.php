{{-- Đọc trước, bấm Sửa mới hiện ô nhập. $flagged = các trường còn điểm rà soát. --}}
@php
    $sections = \Modules\RoleProfile\Models\RoleProfile::SECTIONS;
    $groups   = [
        'Thông tin chung'      => ['responsibility_scope', 'rank', 'location'],
        'Quan hệ và quyền hạn' => ['process', 'authority', 'internal_relations', 'external_relations', 'working_conditions'],
        'Yêu cầu với người đảm nhiệm' => ['education', 'training', 'experience', 'qualities', 'other_requirements'],
    ];
    $own     = ['responsibility_scope' => 'Phạm vi trách nhiệm'];
    $editing = $editable && $errors->hasAny(['responsibility_scope', 'job_description', 'job_description.*']);
@endphp
<form method="POST" action="{{ route('backend.role-profiles.update', $roleProfile) }}" x-data="{ editing: @js($editing) }">
    @csrf @method('PUT')
    <div class="flex items-center justify-between gap-3 mb-4">
        <h2 class="font-semibold text-lg">Mô tả công việc</h2>
        @if ($editable)<button type="button" class="btn btn-outline btn-sm" x-show="!editing" @click="editing = true">Sửa</button>@endif
    </div>
    <div class="space-y-6">
        @foreach ($groups as $title => $fields)
        @php $empty = collect($fields)->filter(fn ($field) => blank(isset($own[$field]) ? $roleProfile->$field : ($roleProfile->job_description[$field] ?? null))); @endphp
        <div>
            <h3 class="font-semibold text-sm border-b border-base-200 pb-2 mb-2">{{ $title }}</h3>
            <dl class="divide-y divide-base-200">
                @foreach ($fields as $field)
                @php
                    $isOwn = isset($own[$field]);
                    $saved = $isOwn ? $roleProfile->$field : ($roleProfile->job_description[$field] ?? '');
                    $text  = old($isOwn ? $field : "job_description.$field", $saved) ?? '';
                    $name  = $isOwn ? $field : "job_description[$field]";
                @endphp
                <div class="grid gap-1 lg:grid-cols-4 lg:gap-6 py-3 text-sm" @if (blank($saved)) x-show="editing" x-cloak @endif>
                    <dt class="text-base-content/70"><label for="jd-{{ $field }}">{{ $own[$field] ?? $sections[$field] }}</label>
                        @if ($flagged->contains($isOwn ? $field : "job_description.$field"))<a href="#ra-soat" @click.prevent="go('ra-soat')" class="badge badge-sm badge-warning">Cần rà soát</a>@endif</dt>
                    <dd class="lg:col-span-3 min-w-0">
                        <div x-show="!editing" class="max-w-prose break-words whitespace-pre-line">{{ $saved }}</div>
                        @if ($editable)
                        <div x-show="editing" x-cloak>
                            <textarea id="jd-{{ $field }}" name="{{ $name }}" rows="{{ min(12, max(2, substr_count($text, "\n") + intdiv(mb_strlen($text), 100) + 1)) }}" class="textarea textarea-bordered textarea-sm w-full">{{ $text }}</textarea>
                        </div>
                        @endif
                    </dd>
                </div>
                @endforeach
            </dl>
            @if ($empty->isNotEmpty())<p x-show="!editing" class="text-sm text-base-content/70 py-2">Chưa có: {{ $empty->map(fn ($field) => mb_strtolower($own[$field] ?? $sections[$field]))->implode(', ') }}.</p>@endif
        </div>
        @endforeach
    </div>
    @if ($editable)
    <div class="flex justify-end gap-2 mt-4" x-show="editing" x-cloak>
        <button type="reset" class="btn btn-ghost btn-sm" @click="editing = false">Hủy</button>
        <button class="btn btn-primary btn-sm">Lưu mô tả</button>
    </div>
    @endif
</form>

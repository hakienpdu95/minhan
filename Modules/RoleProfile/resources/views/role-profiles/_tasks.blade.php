@php($columns = ['description' => 'Công việc cụ thể', 'expected_output' => 'Kết quả đầu ra', 'evaluation_criteria' => 'Tiêu chí đánh giá'])
<div x-data="{ adding: @js($editable && $roleProfile->tasks->isEmpty()) }">
    <div class="flex items-center justify-between gap-3 mb-4">
        <h2 class="font-semibold text-lg">Nhiệm vụ chính</h2>
        @if ($editable)<button type="button" class="btn btn-outline btn-sm" x-show="!adding" @click="adding = true">Thêm nhiệm vụ</button>@endif
    </div>

    @if ($editable)
    <form x-show="adding" x-cloak method="POST" action="{{ route('backend.role-profiles.tasks.store', $roleProfile) }}" class="border border-base-300 rounded-box p-4 mb-4">
        @csrf
        @include('roleprofile::role-profiles._task_fields', ['task' => null])
        <div class="flex justify-end gap-2 mt-3">
            <button type="reset" class="btn btn-ghost btn-sm" @click="adding = false">Hủy</button>
            <button class="btn btn-primary btn-sm">Thêm nhiệm vụ</button>
        </div>
    </form>
    @endif

    <ol class="divide-y divide-base-200">
        @forelse ($roleProfile->tasks as $task)
        <li class="py-4" x-data="{ editing: false }">
            <div class="flex items-start justify-between gap-3">
                <h3 class="font-medium">{{ $loop->iteration }}. {{ $task->name }}
                    @if ($flagged->contains(fn ($field) => str_starts_with($field, "tasks.{$task->order_column}.")))<a href="#ra-soat" @click.prevent="go('ra-soat')" class="badge badge-sm badge-warning">Cần rà soát</a>@endif</h3>
                @if ($editable)<button type="button" class="btn btn-ghost btn-xs" x-show="!editing" @click="editing = true" aria-label="Sửa nhiệm vụ {{ $loop->iteration }}">Sửa</button>@endif
            </div>
            <div x-show="!editing">
                <dl class="grid gap-3 lg:grid-cols-3 lg:gap-6 mt-2 text-sm">
                    @foreach ($columns as $field => $label)
                    <div class="min-w-0"><dt class="text-xs text-base-content/70">{{ $label }}</dt>
                        <dd class="break-words whitespace-pre-line">@if (filled($task->$field)){{ $task->$field }}@else<span class="text-base-content/60">Chưa có</span>@endif</dd></div>
                    @endforeach
                </dl>
            </div>
            @if ($editable)
            <div x-show="editing" x-cloak class="mt-3">
                <form id="task-{{ $task->id }}" method="POST" action="{{ route('backend.role-profiles.tasks.update', [$roleProfile, $task]) }}">
                    @csrf @method('PUT')
                    @include('roleprofile::role-profiles._task_fields')
                </form>
                <div class="flex justify-end gap-2 mt-3">
                    <form method="POST" action="{{ route('backend.role-profiles.tasks.destroy', [$roleProfile, $task]) }}" onsubmit="return confirm('Xóa nhiệm vụ này?');" class="mr-auto">
                        @csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa</button>
                    </form>
                    <button type="reset" form="task-{{ $task->id }}" class="btn btn-ghost btn-sm" @click="editing = false">Hủy</button>
                    <button form="task-{{ $task->id }}" class="btn btn-primary btn-sm">Lưu nhiệm vụ</button>
                </div>
            </div>
            @endif
        </li>
        @empty
        <li class="text-sm text-base-content/70 py-4">Chưa có nhiệm vụ nào.</li>
        @endforelse
    </ol>
</div>

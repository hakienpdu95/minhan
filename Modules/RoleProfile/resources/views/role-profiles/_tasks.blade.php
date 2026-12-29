<div class="space-y-2 mb-4">
    @forelse($roleProfile->tasks as $task)
    <details class="border border-base-200 rounded-box">
        <summary class="cursor-pointer px-4 py-2 text-sm">
            <span class="font-medium">{{ $loop->iteration }}. {{ $task->name }}</span>
            @if($task->frequency)<span class="text-base-content/60">· {{ $task->frequency }}</span>@endif
            @if($task->complexity_level)<span class="badge badge-sm {{ $task->complexity_level->badgeClass() }}">Độ phức tạp: {{ $task->complexity_level->label() }}</span>@endif
            @if($task->risk_level)<span class="badge badge-sm {{ $task->risk_level->badgeClass() }}">Độ rủi ro: {{ $task->risk_level->label() }}</span>@endif
        </summary>
        <div class="px-4 pb-4 pt-2">
            <form id="task-{{ $task->id }}" method="POST" action="{{ route('backend.role-profiles.tasks.update', [$roleProfile, $task]) }}" class="grid grid-cols-1 lg:grid-cols-3 gap-3">
                @csrf @method('PUT')
                <label class="form-control lg:col-span-3"><span class="label-text text-xs pb-1">Tên nhiệm vụ</span>
                    <input name="name" value="{{ $task->name }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
                @foreach(['description' => 'Công việc cụ thể', 'expected_output' => 'Kết quả đầu ra', 'evaluation_criteria' => 'Tiêu chí đánh giá'] as $field => $label)
                <label class="form-control"><span class="label-text text-xs pb-1">{{ $label }}</span>
                    <textarea name="{{ $field }}" rows="{{ min(12, max(3, intdiv(mb_strlen((string) $task->$field), 45) + 1)) }}" class="textarea textarea-bordered textarea-sm w-full">{{ $task->$field }}</textarea></label>
                @endforeach
            </form>
            <div class="flex justify-end gap-2 mt-3">
                <form method="POST" action="{{ route('backend.role-profiles.tasks.destroy', [$roleProfile, $task]) }}" onsubmit="return confirm('Xóa nhiệm vụ này?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn btn-ghost btn-sm text-error">Xóa</button>
                </form>
                <button type="submit" form="task-{{ $task->id }}" class="btn btn-primary btn-sm">Lưu nhiệm vụ</button>
            </div>
        </div>
    </details>
    @empty
    <p class="text-center text-base-content/60 text-sm py-4">Chưa có nhiệm vụ nào.</p>
    @endforelse
</div>

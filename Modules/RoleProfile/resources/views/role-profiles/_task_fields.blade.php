{{-- Ô nhập một nhiệm vụ, dùng cho cả thêm ($task = null) và sửa. Cần $columns. --}}
<div class="grid gap-3 lg:grid-cols-3">
    <label class="flex flex-col lg:col-span-3"><span class="text-xs font-medium mb-1">Tên nhiệm vụ</span>
        <input name="name" value="{{ $task?->name }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
    @foreach ($columns as $field => $label)
    <label class="flex flex-col"><span class="text-xs font-medium mb-1">{{ $label }}</span>
        <textarea name="{{ $field }}" rows="{{ min(12, max(3, intdiv(mb_strlen((string) $task?->$field), 45) + 1)) }}" class="textarea textarea-bordered textarea-sm w-full">{{ $task?->$field }}</textarea></label>
    @endforeach
</div>

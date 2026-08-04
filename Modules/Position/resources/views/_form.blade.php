@php $p = $position; @endphp

<div class="form-control">
    <label class="label label-text text-sm">Mã vị trí <span class="text-error">*</span></label>
    <input type="text" name="code" value="{{ old('code', $p?->code) }}" required maxlength="50"
           class="input input-bordered input-sm w-full font-mono uppercase @error('code') input-error @enderror">
    @error('code')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
</div>

<div class="form-control">
    <label class="label label-text text-sm">Tên vị trí <span class="text-error">*</span></label>
    <input type="text" name="title" value="{{ old('title', $p?->title) }}" required maxlength="255"
           class="input input-bordered input-sm w-full @error('title') input-error @enderror">
    @error('title')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div class="form-control">
        <label class="label label-text text-sm">Phòng ban <span class="text-error">*</span></label>
        <select name="department_id" required class="select select-bordered select-sm w-full @error('department_id') select-error @enderror">
            <option value="">— Chọn phòng ban —</option>
            @foreach($departments as $d)
                <option value="{{ $d->id }}" @selected(old('department_id', $p?->department_id) == $d->id)>{{ $d->name }}</option>
            @endforeach
        </select>
        @error('department_id')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
    </div>

    <div class="form-control">
        <label class="label label-text text-sm">Chức danh (Job Title)</label>
        <select name="job_title_id" class="select select-bordered select-sm w-full">
            <option value="">— Không gắn —</option>
            @foreach($jobTitles as $jt)
                <option value="{{ $jt->id }}" @selected(old('job_title_id', $p?->job_title_id) == $jt->id)>{{ $jt->name }}</option>
            @endforeach
        </select>
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div class="form-control">
        <label class="label label-text text-sm">Quản lý trực tiếp (manager position)</label>
        <select name="manager_position_id" class="select select-bordered select-sm w-full @error('manager_position_id') select-error @enderror">
            <option value="">— Không có —</option>
            @foreach($managers as $m)
                <option value="{{ $m->id }}" @selected(old('manager_position_id', $p?->manager_position_id) == $m->id)>{{ $m->title }} ({{ $m->code }})</option>
            @endforeach
        </select>
        @error('manager_position_id')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
    </div>

    <div class="form-control">
        <label class="label label-text text-sm">Headcount <span class="text-error">*</span></label>
        <input type="number" name="headcount" min="1" value="{{ old('headcount', $p?->headcount ?? 1) }}" required
               class="input input-bordered input-sm w-full @error('headcount') input-error @enderror">
        @error('headcount')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="form-control">
        <label class="label label-text text-sm">Trạng thái</label>
        <select name="status" class="select select-bordered select-sm w-full">
            @foreach($statuses as $s)
                <option value="{{ $s->value }}" @selected(old('status', $p?->status?->value ?? 'draft') === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
    </div>
    <div class="form-control">
        <label class="label label-text text-sm">Hiệu lực từ</label>
        <input type="date" name="effective_from" value="{{ old('effective_from', $p?->effective_from?->format('Y-m-d')) }}"
               class="input input-bordered input-sm w-full">
    </div>
    <div class="form-control">
        <label class="label label-text text-sm">Hiệu lực đến</label>
        <input type="date" name="effective_to" value="{{ old('effective_to', $p?->effective_to?->format('Y-m-d')) }}"
               class="input input-bordered input-sm w-full @error('effective_to') input-error @enderror">
        @error('effective_to')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
    </div>
</div>

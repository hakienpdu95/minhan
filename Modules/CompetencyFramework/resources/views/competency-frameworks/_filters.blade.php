{{-- Lọc Bộ chuẩn theo nhóm và từ khóa. $action: địa chỉ trang, $frameworks: danh sách khung để chọn (nếu có). --}}
<form method="GET" action="{{ $action }}" class="flex flex-wrap items-end gap-3 mb-4">
    @if (($frameworks ?? collect())->count() > 1)
    <label class="flex flex-col grow sm:grow-0"><span class="text-xs font-medium mb-1">Khung</span>
        <select name="framework" class="select select-bordered select-sm w-full" onchange="this.form.group.value = ''; this.form.submit()">
            @foreach ($frameworks as $item)<option value="{{ $item->code }}" @selected($item->is($framework))>{{ $item->name }} ({{ $item->version }})</option>@endforeach
        </select></label>
    @elseif (isset($filters['framework']))
    <input type="hidden" name="framework" value="{{ $filters['framework'] }}">
    @endif
    <div class="flex flex-col w-full sm:w-64"><label for="group" class="text-xs font-medium mb-1">Nhóm</label>
        <select id="group" name="group" class="select select-bordered select-sm w-full ts-init" onchange="this.form.submit()"><option value="">Tất cả nhóm</option>
            @foreach ($groups as $group)<option value="{{ $group['code'] }}" @selected(($filters['group'] ?? null) === $group['code'])>{{ $group['name'] }}</option>@endforeach
        </select></div>
    <label class="flex flex-col grow"><span class="text-xs font-medium mb-1">Tên, định nghĩa hoặc mã</span>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" class="input input-bordered input-sm w-full"></label>
    <button class="btn btn-outline btn-sm">Tìm</button>
</form>

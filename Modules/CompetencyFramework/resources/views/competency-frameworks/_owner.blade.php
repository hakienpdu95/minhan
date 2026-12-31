{{-- Chọn chủ của khung. $id: id ô chọn; $owners: danh sách tổ chức; $value: đang chọn; $required. --}}
<div class="flex flex-col min-w-0"><label for="{{ $id }}" class="text-xs font-medium mb-1">Khung của tổ chức nào</label>
    <select id="{{ $id }}" name="owner" @required($required) class="select select-bordered select-sm w-full ts-init">
        <option value="">Chọn tổ chức</option>
        @if (\App\Support\AreaScope::allOrganizations(auth()->user()))<option value="{{ \Modules\CompetencyFramework\Models\CompetencyFramework::SHARED }}" @selected($value === \Modules\CompetencyFramework\Models\CompetencyFramework::SHARED)>Dùng chung cho mọi tổ chức</option>@endif
        @foreach ($owners as $owner)<option value="{{ $owner->id }}" @selected($value === $owner->id)>{{ $owner->name }}</option>@endforeach
    </select>
    <p class="text-xs text-base-content/70 mt-1">{{ $hint }}</p></div>

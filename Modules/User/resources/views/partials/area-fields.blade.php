{{-- Địa bàn phụ trách, chỉ hiện với vai trò làm việc theo địa bàn. Nằm trong x-data có selectedRole. --}}
@foreach ([
    ['ward_officer', 'ward_codes', 'Xã, phường phụ trách' . ($areas['province'] ? ' thuộc ' . $areas['province'] : ' (chưa khai tỉnh triển khai nên chưa có danh sách)'), 'Chọn xã, phường', $areas['wards']->pluck('name', 'ward_code'), $areas['ward_codes']],
    ['zone_manager', 'zone_ids', 'Khu công nghiệp phụ trách' . ($areas['province'] ? ' thuộc ' . $areas['province'] : ' (chưa khai tỉnh triển khai nên chưa có danh sách)'), 'Chọn khu công nghiệp', $areas['zones']->pluck('name', 'id'), $areas['zone_ids']],
] as [$role, $field, $label, $placeholder, $options, $current])
<div class="form-control mb-5" x-show="selectedRole === '{{ $role }}'">
    <label class="label py-0 pb-1.5" for="{{ $field }}"><span class="label-text font-medium">{{ $label }} <span class="text-error">*</span></span></label>
    <select id="{{ $field }}" name="{{ $field }}[]" multiple class="select select-bordered select-sm w-full ts-init" data-ts-placeholder="{{ $placeholder }}">
        @foreach ($options as $value => $name)<option value="{{ $value }}" @selected(in_array((string) $value, (array) old($field, $current), true))>{{ $name }}</option>@endforeach
    </select>
    @if ($options->isEmpty())<p class="mt-1 text-xs text-warning">Chưa có danh mục, cần nạp danh mục trước.</p>@endif
    @foreach ([...$errors->get($field), ...\Illuminate\Support\Arr::flatten($errors->get($field . '.*'))] as $message)<p class="mt-1 text-xs text-error">{{ $message }}</p>@endforeach
</div>
@endforeach

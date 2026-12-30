@php
    $label = $compact ? 'text-xs font-medium mb-1' : 'label py-0 pb-1.5 label-text font-medium';
@endphp
<div class="grid grid-cols-1 md:grid-cols-2 gap-4">

    <div class="flex flex-col min-w-0">
        <label for="ts-prov-{{ $instanceId }}" class="{{ $label }}"><span>{{ $provinceLabel }}@if($required) <span class="text-error">*</span>@endif</span></label>
        <select id="ts-prov-{{ $instanceId }}" name="{{ $nameProvince }}"
                class="select select-bordered select-sm w-full @error($nameProvince) select-error @enderror"
                @if($required) data-req="Vui lòng chọn tỉnh / thành phố" @endif>
            <option value=""></option>
            @foreach ($provinces as $p)
            <option value="{{ $p->province_code }}"
                    data-place-type="{{ $p->place_type }}"
                    {{ $provinceValue === $p->province_code ? 'selected' : '' }}>{{ $p->name }}</option>
            @endforeach
        </select>
        @error($nameProvince)<p class="mt-1 text-xs text-error form-val-msg">{{ $message }}</p>@enderror
    </div>

    <div class="flex flex-col min-w-0">
        <label for="ts-ward-{{ $instanceId }}" class="{{ $label }}"><span>{{ $wardLabel }}@if($required) <span class="text-error">*</span>@endif</span></label>
        <select id="ts-ward-{{ $instanceId }}" name="{{ $nameWard }}"
                class="select select-bordered select-sm w-full @error($nameWard) select-error @enderror"
                @if($required) data-req="Vui lòng chọn phường, xã" @endif
                @if ($choices !== null) data-choices='@json($choices)' @endif>
            <option value=""></option>
            @foreach ($wards as $ward)<option value="{{ $ward->ward_code }}" @selected($wardValue === $ward->ward_code)>{{ $ward->name }}</option>@endforeach
        </select>
        @error($nameWard)<p class="mt-1 text-xs text-error form-val-msg">{{ $message }}</p>@enderror
    </div>

</div>

@once
@push('scripts')
@vite(['resources/js/modules/tom-select.js'], 'build/backend')
@endpush
@endonce

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.initOrgAddress(
        'ts-prov-{{ $instanceId }}',
        'ts-ward-{{ $instanceId }}',
        @json($provinceValue ?? ''),
        @json($wardValue ?? '')
    );
});
</script>
@endpush

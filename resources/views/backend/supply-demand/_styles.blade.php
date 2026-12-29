{{-- Màu của từng loại số, dùng chung cho trang cung – cầu và trang điều hành. --}}
@push('styles')
<style>
    :root { --sd-supply: #257de0; --sd-demand: #f47230; --sd-quota: #00b894; --sd-graduates: #6a4ce2; }
    [data-theme="dark"] { --sd-supply: #338ced; --sd-demand: #e76624; --sd-quota: #00a888; --sd-graduates: #9887ef; }
    .sd-key { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 6px; }
    .sd-bar { height: 8px; border-radius: 0 4px 4px 0; }
    .sd-bar + .sd-bar { margin-top: 2px; }
</style>
@endpush

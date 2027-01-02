{{-- Ô chọn có tìm kiếm (select.ts-init, Tom Select) và ô chọn ngày dd/mm/yyyy (input.fp-init, Flatpickr), kèm giao diện của hai ô đó. Đặt một lần trong trang có biểu mẫu. --}}
@once
@push('scripts')
@vite(['resources/scss/pages/reporting-periods.scss', 'resources/js/modules/tom-select.js', 'resources/js/modules/flatpickr.js', 'resources/js/modules/form-selects.js'], 'build/backend')
@endpush
@endonce

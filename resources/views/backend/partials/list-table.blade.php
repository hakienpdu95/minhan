{{-- Đi kèm <table data-list-table>; xem resources/js/pages/list-table.js. --}}
@push('styles')
    <x-tabulator-theme />
@endpush
@push('scripts')
    @vite(['resources/js/modules/tabulator.js', 'resources/js/pages/list-table.js'], 'build/backend')
@endpush

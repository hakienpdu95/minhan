{{-- Số dòng theo kết quả và danh sách dòng lỗi; dùng cho cả xem trước và lô đã ghi. --}}
@php($number = fn ($n) => number_format((int) $n, 0, ',', '.'))
<dl class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-5">
    @foreach (['Dòng trong file' => $batch->rows_received, 'Ghi mới' => $batch->rows_created, 'Cập nhật' => $batch->rows_updated, 'Trùng, không đổi' => $batch->rows_duplicate, 'Lỗi, bỏ qua' => $batch->rows_error] as $label => $count)
    <div class="card bg-base-100 border p-3 {{ $label === 'Lỗi, bỏ qua' && $count ? 'border-error' : 'border-base-200' }}"><dt class="text-xs text-base-content/60">{{ $label }}</dt><dd class="text-xl font-bold">{{ $number($count) }}</dd></div>
    @endforeach
</dl>

@if ($batch->errors)
<h2 class="font-semibold mb-2">Dòng lỗi{{ $batch->rows_error > count($batch->errors) ? ' (' . count($batch->errors) . ' dòng đầu)' : '' }}</h2>
<div class="card bg-base-100 shadow-sm border border-base-200 overflow-auto max-h-96 mb-5">
    <table class="table table-sm">
        <thead><tr><th class="w-28">Dòng</th><th>Lý do</th></tr></thead>
        <tbody>@foreach ($batch->errors as $error)<tr><td>{{ $error['line'] ?? '–' }}</td><td>{{ $error['message'] }}</td></tr>@endforeach</tbody>
    </table>
</div>
@endif

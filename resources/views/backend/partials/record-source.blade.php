{{-- Nguồn số liệu, người nhập, người xác nhận của một dòng khai theo kỳ. Nhận $record, $history. --}}
<section class="card bg-base-100 border border-base-200 p-5">
    <h2 class="font-semibold mb-3">Nguồn số liệu và xác nhận</h2>
    <dl class="grid grid-cols-[8.5rem_minmax(0,1fr)] sm:grid-cols-[11rem_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-sm">
        <dt class="text-base-content/70">Kỳ báo cáo</dt><dd>{{ $record->period->name }}</dd>
        <dt class="text-base-content/70">Nguồn số liệu</dt><dd>{{ $record->dataSource->name }}@if ($record->importBatch)<p class="text-xs text-base-content/70 mt-0.5">Nạp từ file ngày {{ $record->importBatch->created_at->format('d/m/Y') }}, số liệu chốt đến {{ $record->importBatch->cutoff_date->format('d/m/Y') }}</p>@endif</dd>
        <dt class="text-base-content/70">Nhập, sửa gần nhất</dt><dd>{{ $record->enterer?->name ?? 'Không ghi người nhập' }}, {{ ($history->last(fn ($log) => in_array(Str::afterLast($log->action, '.'), ['created', 'updated'], true))?->created_at ?? $record->created_at)->format('H:i d/m/Y') }}</dd>
        <dt class="text-base-content/70">Xác nhận</dt><dd>{{ $record->confirmed_at ? ($record->confirmer?->name ?? 'Không rõ') . ', ' . $record->confirmed_at->format('H:i d/m/Y') : 'Chưa xác nhận' }}</dd>
    </dl>
</section>

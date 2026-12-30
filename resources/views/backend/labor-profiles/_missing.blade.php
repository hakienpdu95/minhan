{{-- Hồ sơ đã đủ chưa, khác gì kỳ trước. --}}
@php([$missing, $changed] = [$overview->missing(), $overview->changed()])
<div class="card bg-base-100 border border-base-200 px-5 py-3 mb-4 text-sm grid gap-1">
    <p><b>Đã có {{ $overview->total() - count($missing) }}/{{ $overview->total() }} thông tin.</b> {{ $missing ? 'Còn thiếu: ' . mb_strtolower(implode(', ', $missing)) . '.' : 'Không thiếu thông tin nào.' }}</p>
    @if ($overview->previous)<p><b>So với {{ $overview->previous->period->name }}:</b> {{ $changed ? 'khác ở ' . mb_strtolower(implode(', ', $changed)) . '.' : 'không có thay đổi.' }}</p>
    @else<p class="text-base-content/70">Chưa có hồ sơ kỳ trước để so sánh.</p>@endif
</div>

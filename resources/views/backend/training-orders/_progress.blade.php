{{-- Bảng theo dõi toàn tỉnh theo nghề, chỉ cho người xem được số liệu đào tạo toàn tỉnh. Tham số: progress, number. --}}
@php
    $states = [
        'unordered' => ['Chưa có đơn', 'badge-error'],
        'waiting'   => ['Có đơn chờ nhận', 'badge-warning'],
        'running'   => ['Đang đào tạo', 'badge-info'],
        'finished'  => ['Đã dạy xong các đơn', 'badge-ghost'],
        'enough'    => ['Đã đủ', 'badge-success'],
    ];
    $count = array_count_values(array_column($progress['rows'], 'state'));
@endphp
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">Theo dõi theo nghề, {{ \App\Support\Wording::scopeInline() }}</h2>
        <p class="text-sm mt-1">{{ $count['unordered'] ?? 0 }} nghề chưa có đơn, {{ $count['waiting'] ?? 0 }} nghề có đơn đang chờ cơ sở nhận.</p>
        <p class="text-xs text-base-content/60">
            {{ $progress['known'] ? '"Còn thiếu" là số cần tuyển (cả dự kiến và đã xác nhận) trừ số người đang tìm việc.' : 'Kỳ này chốt trước khi hệ thống so khớp theo từng nghề nên không có số còn thiếu.' }}
            Không tính đơn bị từ chối hoặc đã hủy.
            @if ($progress['known'] && \App\Support\OpenPeriodEstimate::applies($period))<b>Còn thiếu: {{ \App\Support\OpenPeriodEstimate::label() }}.</b>@endif
        </p>
    </div>
    <table class="table table-sm">
        <thead><tr><th>Nghề</th><th class="text-right">Còn thiếu</th><th class="text-right">Đã đặt</th><th class="text-right">Cơ sở đã nhận</th><th class="text-right">Đã đào tạo</th><th class="text-right">Vẫn còn thiếu</th><th>Tình trạng</th></tr></thead>
        <tbody>
            @forelse ($progress['rows'] as $row)
            <tr>
                <td class="min-w-48">{{ $row['key'] }} – {{ $row['name'] }}</td>
                @foreach (['shortage', 'ordered', 'taken', 'trained', 'remaining'] as $column)
                <td class="text-right tabular-nums {{ $column === 'remaining' ? 'font-semibold' : '' }}">@if ($row[$column] === null)<span class="font-normal text-base-content/60" title="{{ $progress['known'] ? 'Số người tìm việc quá ít nên không công bố' : 'Kỳ này không lưu số so khớp theo nghề' }}">{{ $progress['known'] ? 'Không công bố' : 'Không có' }}</span>@else{{ $number($row[$column]) }}@endif</td>
                @endforeach
                <td><span class="badge badge-sm whitespace-nowrap {{ $states[$row['state']][1] }}">{{ $states[$row['state']][0] }}</span></td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/60 py-8">Kỳ này không có nghề nào thiếu người và chưa có đơn đặt hàng.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

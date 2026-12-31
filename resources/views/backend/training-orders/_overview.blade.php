{{-- Đơn nâng cao của mọi đơn vị cho cấp trên và quản trị cao nhất: trạng thái từng đơn, số người chỉ ở mức tổng. Tham số: overview, number. --}}
@php($cell = fn (?int $n) => $n === null ? 'Ẩn' : $number($n))
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">Đơn đào tạo nâng cao của các đơn vị</h2>
        <p class="text-xs text-base-content/70">Cho người đang làm, không tính vào số "còn thiếu" của tuyển dụng.@if ($overview['hidden']) Nhóm dưới {{ config('reporting.min_cell_size') }} người bị ẩn, kèm một số ô khác để không trừ ngược ra được.@endif</p>
        @if ($overview['statuses'])
        <p class="text-sm mt-2">Đã đặt <span class="font-semibold">{{ $cell($overview['people']) }}</span> người.@if (isset($overview['statuses']['completed'])) Đơn hoàn thành: đã đào tạo <span class="font-semibold">{{ $cell($overview['trained']) }}</span>, chưa đào tạo <span class="font-semibold">{{ $cell($overview['untrained']) }}</span>. @endif</p>
        <ul class="flex flex-wrap gap-3 text-sm mt-1">@foreach ($overview['statuses'] as $key => $row)<li>{{ \App\Enums\ExchangeStatus::from($key)->label() }}: {{ $number($row['orders']) }} đơn{{ $row['counted'] ? ($row['people'] === null ? ', số người ẩn' : ", {$cell($row['people'])} người") : '' }}</li>@endforeach</ul>
        @endif
    </div>
    <table class="table table-sm">
        <thead><tr><th>Đơn vị đặt</th><th>Cơ sở đào tạo</th><th>Khóa học</th><th>Gửi lúc</th><th>Cần xong trước</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @forelse ($overview['orders'] as $order)
            <tr>
                <td>{{ $order->organization->name }}</td>
                <td>{{ $order->provider->name }}</td>
                <td>{{ $order->course_name ?? $order->offering->academicMajor->name }}</td>
                <td class="whitespace-nowrap">{{ $order->sent_at->format('d/m/Y') }}</td>
                <td class="whitespace-nowrap">{{ $order->needed_by->format('d/m/Y') }}@if ($order->isOverdue())<p class="text-xs text-error">Quá hạn</p>@endif</td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $order->status->badgeClass() }}">{{ $order->status->label() }}</span></td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/70 py-6">Chưa có đơn nâng cao nào được gửi.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if ($overview['orders']->hasPages())<div class="p-3">{{ $overview['orders']->links() }}</div>@endif
</div>

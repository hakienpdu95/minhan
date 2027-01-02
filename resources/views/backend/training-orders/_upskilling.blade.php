{{-- Đơn đào tạo nâng cao, không theo kỳ báo cáo. Tham số: upskilling, canUpskill, number. --}}
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4 flex flex-wrap items-start justify-between gap-2">
        <div>
            <h2 class="font-semibold">Đơn đào tạo nâng cao</h2>
            <p class="text-xs text-base-content/70">Cho người đang làm, dựa trên bản tổng hợp khoảng cách. Không theo kỳ và không tính vào số "còn thiếu" {{ \App\Support\Wording::scopeInline() }}.</p>
        </div>
        @if ($canUpskill)<a href="{{ route('backend.gap-summaries.index') }}" class="btn btn-outline btn-sm">Chọn bản tổng hợp để đặt</a>@endif
    </div>
    <table class="table table-sm">
        <thead><tr><th>Đơn vị đặt</th><th>Cơ sở đào tạo</th><th>Khóa học, năng lực</th><th class="text-right">Số người</th><th>Cần xong trước</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse ($upskilling as ['order' => $order, 'may' => $may])
            <tr>
                <td>{{ $order->organization->name }}</td>
                <td>{{ $order->provider->name }}</td>
                <td class="min-w-48"><a href="{{ route('backend.training-orders.show', $order) }}" class="link">{{ $order->course_name ?? $order->offering->academicMajor->name }}</a><p class="text-xs text-base-content/70">{{ $order->lines->count() }} năng lực</p></td>
                <td class="text-right tabular-nums">{{ $number($order->quantity) }}@if ($order->trained_quantity !== null)<p class="text-xs text-base-content/70 whitespace-nowrap">Đã đào tạo {{ $number($order->trained_quantity) }}</p>@endif</td>
                <td class="whitespace-nowrap">{{ $order->needed_by->format('d/m/Y') }}@if ($order->isOverdue())<p class="text-xs text-error">Quá hạn</p>@endif</td>
                <td>@include('backend.partials.exchange-status', ['request' => $order])</td>
                <td>@include('backend.partials.exchange-actions', ['request' => $order, 'may' => $may, 'route' => 'backend.training-orders'])</td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/70 py-6">Chưa có đơn nâng cao nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

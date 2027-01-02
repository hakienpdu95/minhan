{{-- Đơn đào tạo cho nhu cầu tuyển dụng của kỳ, hoặc của một nhu cầu. Tham số: orders, chosen, number. --}}
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <h2 class="font-semibold px-4 pt-4">{{ $chosen ? 'Đơn đã đặt cho nhu cầu này' : 'Đơn đào tạo cho nhu cầu tuyển dụng' }}</h2>
    <table class="table table-sm">
        <thead><tr><th>Doanh nghiệp</th><th>Cơ sở đào tạo</th><th>Nghề, ngành</th><th class="text-right">Số người</th><th>Yêu cầu</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse ($orders as ['order' => $order, 'may' => $may])
            <tr>
                <td>{{ $order->organization->name }}</td>
                <td>{{ $order->provider->name }}</td>
                <td class="min-w-48">{{ $order->jobCategory->code }} – {{ $order->jobCategory->name }}<p class="text-xs text-base-content/70">{{ $order->academicMajor->optionLabel() }}</p></td>
                <td class="text-right tabular-nums">{{ $number($order->quantity) }}@if ($order->trained_quantity !== null)<p class="text-xs text-base-content/70 whitespace-nowrap">Đã đào tạo {{ $number($order->trained_quantity) }}</p>@endif</td>
                <td class="text-xs">@if ($order->needed_by)<p class="whitespace-nowrap">Cần trước {{ $order->needed_by->format('d/m/Y') }}</p>@endif{{ $order->note }}</td>
                <td>@include('backend.partials.exchange-status', ['request' => $order])</td>
                <td class="text-right">
                    @include('backend.partials.exchange-actions', ['request' => $order, 'may' => $may, 'route' => 'backend.training-orders'])
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/60 py-8">Chưa có đơn nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@if ($orders->hasPages())<div class="mb-5">{{ $orders->links() }}</div>@endif

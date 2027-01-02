<table class="table table-sm">
    <thead><tr>@if ($manyUnits)<th>Đơn vị</th>@endif<th>Nghề</th><th>Xã, phường</th><th class="text-right">Cần tuyển</th><th class="text-right">Chưa đặt</th><th class="text-right" title="Số cần tuyển trừ số người đang tìm việc và các đơn đã đặt cho nghề đó">{{ \App\Support\Wording::scope() }} còn thiếu</th><th class="text-right">Cơ sở dạy</th><th></th></tr></thead>
    <tbody>
        @foreach ($rows as ['demand' => $demand, 'own' => $own, 'short' => $short, 'schools' => $schools, 'blocked' => $why])
        <tr>
            @if ($manyUnits)<td>{{ $demand->organization->name }}</td>@endif
            <td class="min-w-48">{{ $demand->jobCategory->name }} <span class="text-base-content/70">{{ $demand->jobCategory->code }}</span></td>
            <td>{{ $demand->ward->province_code === config('reporting.province_code') ? $demand->ward->name : $demand->ward->fullName() }}</td>
            <td class="text-right tabular-nums">{{ $number($demand->quantity) }}</td>
            <td class="text-right tabular-nums">{{ $number($own) }}</td>
            <td class="text-right tabular-nums">@if ($short === null)<span class="text-base-content/70" title="Số người tìm việc quá ít nên không công bố">Không công bố</span>@else{{ $number($short) }}@endif</td>
            <td class="text-right tabular-nums">{{ $schools }}</td>
            <td class="text-right whitespace-nowrap">@if ($why === null)<a href="{{ route('backend.training-orders.index', ['period' => $period->id, 'demand' => $demand->id]) }}" class="btn btn-outline btn-xs">Đặt hàng</a>@else<span class="text-xs text-base-content/70">{{ $why }}</span>@endif</td>
        </tr>
        @endforeach
    </tbody>
</table>

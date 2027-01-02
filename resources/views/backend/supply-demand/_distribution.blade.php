{{-- $of = tổng số người của cách chia này; bỏ trống thì là mọi hồ sơ đã xác nhận. --}}
@php
    $whole   = isset($of) ? $of() : $report['total'];
    $ordered = array_replace(array_intersect_key($names, $counts), array_key_exists('?', $counts) && $counts['?'] !== 0 ? ['?' => 'Chưa có thông tin'] : []);
    $max     = max(1, ...array_values(array_map(intval(...), $counts)));
@endphp
<div class="card bg-base-100 shadow-sm border border-base-200 p-4">
    <h2 class="font-semibold">{{ $title }}</h2>
    @if ($note)<p class="text-xs text-base-content/70">{{ $note }}</p>@endif
    <table class="w-full text-sm mt-2">
        <thead class="sr-only"><tr><th>{{ $title }}</th><th>Biểu đồ</th><th>Số người</th><th>Tỷ lệ</th></tr></thead>
        <tbody>
            @foreach ($ordered as $key => $name)
            @php($share = $counts[$key] === null || ! $whole ? null : number_format($counts[$key] / $whole * 100, 1, ',', '.') . '%')
            <tr title="{{ $name }}: {{ $counts[$key] === null ? 'đã ẩn' : $counts[$key] . ' người' . ($share ? ", {$share}" : '') }}">
                <td class="py-1 pr-3 w-2/5">{{ $name }}</td>
                <td class="py-1"><div class="sd-bar" style="width:{{ round(($counts[$key] ?? 0) / $max * 100, 1) }}%;background:var(--sd-supply)"></div></td>
                <td class="py-1 pl-3 w-14 text-right tabular-nums">@include('backend.supply-demand._number', ['n' => $counts[$key]])</td>
                <td class="py-1 pl-2 w-16 text-right tabular-nums text-base-content/70">{{ $share }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>

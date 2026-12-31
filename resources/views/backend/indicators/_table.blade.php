{{-- Bảng chỉ số từ IndicatorBoard. Tham số: title, note, tally, items. Ô không có giá trị đã là null từ máy chủ. --}}
@php
    use App\Services\IndicatorBoard as Board;

    $n     = fn (int|float $value, int $decimals = 0) => number_format($value, $decimals, ',', '.');
    $value = fn (array $row, array $formula) => $formula['multiplier'] === 100 ? $n($row['value'], 1) . '%' : $n($row['value'], 2);
    $state = [Board::HIDDEN => 'Ẩn vì có nhóm ít người', Board::EMPTY => 'N/A, chưa có số để chia', Board::MISSING => 'Chưa lưu đủ chi tiết để tính', Board::NOT_DUE => 'Chưa có đơn tới hạn'];
@endphp
<section class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">{{ $title }}</h2>
        <p class="text-xs text-base-content/70">{{ $note }}</p>
        @if ($tally)<p class="text-sm mt-1"><b>Hồ sơ lao động.</b> {{ $tally }}. Chỉ số về lao động chỉ tính trên hồ sơ đã xác nhận.</p>@endif
    </div>
    <table class="table table-sm">
        <thead><tr><th>Chỉ số</th><th class="text-right">Giá trị</th><th>Độ phủ</th><th>Mục tiêu</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @foreach ($items as $item)
            <tr class="align-top">
                <td class="max-w-md">
                    <p class="font-medium">{{ $item['name'] }} @if (str_starts_with($item['code'], 'HPI'))<span class="font-normal text-xs text-base-content/70">{{ $item['code'] }}</span>@endif</p>
                    <p class="text-xs text-base-content/70">{{ $item['formula']['reading'] }}</p>
                    @foreach ($item['notes'] as $line)<p class="text-xs">{{ $line }}</p>@endforeach
                    @if ($item['breakdown'] !== [])
                    <details class="text-xs mt-1"><summary class="cursor-pointer">Theo vị trí ({{ count($item['breakdown']) }})</summary>
                        <ul class="mt-1">@foreach ($item['breakdown'] as $row)<li class="flex justify-between gap-3"><span>{{ $row['name'] }}</span><span class="tabular-nums">{{ $row['value'] === null ? ($row['state'] === Board::HIDDEN ? 'Ẩn' : 'N/A') : $value($row, $item['formula']) . ' (' . $n($row['numerator']) . '/' . $n($row['denominator']) . ')' }}</span></li>@endforeach</ul>
                    </details>
                    @endif
                    <details class="text-xs mt-1"><summary class="cursor-pointer">Công thức</summary>
                        <p class="mt-1"><b>Tử số:</b> {{ $item['formula']['numerator'] }}.</p>
                        <p><b>Mẫu số:</b> {{ $item['formula']['denominator'] }}.</p>
                    </details>
                </td>
                <td class="text-right tabular-nums">
                    @if ($item['value'] === null)<span class="text-base-content/70">{{ $state[$item['state']] }}</span>
                    @else<p class="text-xl font-semibold whitespace-nowrap">{{ $item['estimate'] ? '≈ ' : '' }}{{ $value($item, $item['formula']) }}</p>
                    @if ($item['formula']['multiplier'] === 1)<p class="text-xs text-base-content/70">{{ $item['unit'] }}</p>@endif
                    <p class="text-xs text-base-content/70 whitespace-nowrap">{{ $item['estimate'] ? '≈ ' : '' }}{{ $n($item['numerator']) }}/{{ $n($item['denominator']) }}</p>@endif
                </td>
                <td class="text-xs">@if ($item['coverage'] === null)<span class="text-base-content/70">–</span>
                    @else<p class="text-sm tabular-nums">{{ $n($item['coverage'], 1) }}%</p>
                    <p class="text-base-content/70">{{ $n($item['covered']) }}/{{ $n($item['population']) }} {{ $item['formula']['coverage'] }}@if ($gap = $item['population'] - $item['covered']), {{ $n($gap) }} {{ $item['formula']['missing'] }} @endif</p>@endif</td>
                <td class="text-xs">{{ $item['target'] ?? '–' }}</td>
                <td class="text-xs">
                    @if ($item['state'] === Board::MISSING)–
                    @else<p><span class="badge badge-sm {{ $item['status'] === 'approved' ? 'badge-success' : 'badge-warning' }}">{{ $item['status'] === 'approved' ? 'Đã phê duyệt' : 'Số theo dõi' }}</span></p>
                    <p class="text-base-content/70 mt-1">{{ $item['status'] === 'approved' ? ($item['approval_ref'] ?? '') : 'Công thức chưa phê duyệt chính thức' }}</p>
                    @if ($item['sample'])<p class="mt-1"><span class="badge badge-sm badge-ghost">Số mẫu</span></p>@endif @endif
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</section>

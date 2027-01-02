{{-- Bảng theo từng nghề không có cột đang làm việc: thêm một cột người là thêm một cách trừ ngược. --}}
@php($showEmployed = $showEmployed ?? true)
@php($max = max(1, ...array_map(fn ($r) => max($r['unemployed'] ?? 0, $r['demand']), $rows ?: [['unemployed' => 0, 'demand' => 0]])))
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto" x-data="{ all: false }">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">{{ $title }}</h2>
        <p class="text-xs text-base-content/70">{{ $note }}</p>
    </div>
    <table class="table table-sm">
        <thead>
            <tr>
                <th>{{ $column }}</th>
                @foreach ($codeColumns ?? [] as $label)<th class="whitespace-nowrap">{{ $label }}</th>@endforeach
                @if ($showEmployed)<th class="text-right">Đang làm việc</th>@endif
                <th class="text-right whitespace-nowrap"><span class="sd-key" style="background:var(--sd-supply)"></span>Đang tìm việc</th>
                <th class="text-right whitespace-nowrap"><span class="sd-key" style="background:var(--sd-demand)"></span>Cần tuyển</th>
                <th class="w-1/3"><span class="sr-only">Biểu đồ so sánh</span></th>
                <th class="text-right">Chênh lệch</th>
                <th class="text-right whitespace-nowrap" title="Người đang tìm việc so với số cần tuyển">Đáp ứng</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
            <tr @if ($loop->index >= 10) x-show="all" x-cloak @endif>
                <td class="min-w-48">{{ $row['name'] }}</td>
                @foreach (isset($codeColumns) ? $row['codes'] : [] as $code)<td class="tabular-nums">{{ $code ?? '–' }}</td>@endforeach
                @if ($showEmployed)<td class="text-right tabular-nums">@include('backend.supply-demand._number', ['n' => $row['employed']])</td>@endif
                <td class="text-right tabular-nums">@include('backend.supply-demand._number', ['n' => $row['unemployed']])</td>
                <td class="text-right tabular-nums">{{ number_format($row['demand'], 0, ',', '.') }}</td>
                <td title="{{ $row['name'] }}: đang tìm việc {{ $row['unemployed'] ?? 'đã ẩn' }}, cần tuyển {{ $row['demand'] }}">
                    <div class="sd-bar" style="width:{{ round(($row['unemployed'] ?? 0) / $max * 100, 1) }}%;background:var(--sd-supply)"></div>
                    <div class="sd-bar" style="width:{{ round($row['demand'] / $max * 100, 1) }}%;background:var(--sd-demand)"></div>
                </td>
                <td class="text-right tabular-nums whitespace-nowrap">
                    @if ($row['gap'] === null) —
                    @elseif ($row['gap'] > 0) <span class="font-semibold">Thiếu {{ number_format($row['gap'], 0, ',', '.') }}</span>
                    @elseif ($row['gap'] < 0) Dư {{ number_format(-$row['gap'], 0, ',', '.') }}
                    @else Cân bằng @endif
                </td>
                <td class="text-right tabular-nums">{{ $row['gap'] === null || $row['demand'] === 0 ? '—' : min(100, (int) floor($row['unemployed'] / $row['demand'] * 100)) . '%' }}</td>
            </tr>
            @empty
            <tr><td colspan="{{ 7 + count($codeColumns ?? []) }}" class="text-center text-base-content/70 py-8">Chưa có số liệu.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if (count($rows) > 10)<button type="button" class="btn btn-ghost btn-sm m-2 self-start" x-show="! all" @click="all = true">Xem tất cả {{ count($rows) }} dòng</button>@endif
</div>

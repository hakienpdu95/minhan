@extends('layouts.backend')
@section('title', 'Trang điều hành')

@section('content')
@include('backend.supply-demand._styles')
@php
    use App\Services\CollectionProgress as Progress;
    use App\Support\Navigation;

    $number = fn (?int $n) => $n === null ? 'Ẩn' : number_format($n, 0, ',', '.');
    $rate   = fn (?float $n) => $n === null ? 'chưa tính được' : number_format($n, 1, ',', '.') . '%';
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Trang điều hành</h1>
        <p class="text-sm text-base-content/60 mt-0.5">{{ config('reporting.scope_label') }} @if ($period)· {{ $period->name }} · <span class="badge badge-sm whitespace-nowrap {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span>@endif</p>
    </div>
    @if ($period)
    <div class="flex flex-wrap items-end gap-2">
    @if (\App\Services\PeriodReport::available($period))
    <a href="{{ route('backend.executive-dashboard.export', [$period, 'xlsx']) }}" class="btn btn-outline btn-sm">Tải Excel</a>
    <a href="{{ route('backend.executive-dashboard.export', [$period, 'pdf']) }}" class="btn btn-outline btn-sm">Tải PDF</a>
    @else
    <span class="text-xs text-base-content/70 self-center">Chốt kỳ xong mới tải được báo cáo.</span>
    @endif
    @if ($url = \App\Support\Navigation::link('backend.indicators.index', auth()->user(), ['period' => $period->id]))<a href="{{ $url }}" class="btn btn-outline btn-sm">Chỉ số</a>@endif
    <form method="GET"><label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
        <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
            @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
        </select></label><noscript><button class="btn btn-sm">Xem</button></noscript></form>
    </div>
    @endif
</div>

@if ($errors->any())<div class="alert alert-error text-sm mb-5">{{ $errors->first() }}</div>@endif

@if (! $data)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/60">Chưa có kỳ nào có số liệu.</div>
@else
@php
    [$now, $before] = [$data['now'], $data['before']];
    $link  = fn (string $route, array $query = []) => Navigation::link($route, auth()->user(), ['period' => $period->id, ...$query]);
    $trend = function (string $key, bool $percent = false) use ($now, $before) {
        if (! $before || $now[$key] === null || $before[$key] === null) {
            return null;
        }
        $change = round($now[$key] - $before[$key], 1);

        return ($change == 0 ? 'Không đổi' : ($change > 0 ? 'Tăng ' : 'Giảm ') . number_format(abs($change), $percent ? 1 : 0, ',', '.') . ($percent ? ' điểm %' : '')) . " so với {$before['period']->code}";
    };
    $tiles = [
        ['Cần tuyển', $number($now['demand']), 'Đã xác nhận ' . $number($now['confirmed']), $trend('demand')],
        ['Đang tìm việc', $number($now['seeking']), 'Trong ' . $number($now['total']) . ' hồ sơ lao động', $trend('seeking')],
        ['Còn thiếu', $now['shortage'] === null ? 'Không có số' : $number($now['shortage']), $now['short_jobs'] === null ? 'Kỳ này không lưu số theo từng nghề' : "Ở {$now['short_jobs']} nghề" . ($now['hidden_jobs'] ? ", chưa kể {$now['hidden_jobs']} nghề bị ẩn số" : ''), $trend('shortage')],
        ['Lao động qua đào tạo', $rate($now['trained_rate']), $now['trained_rate'] === null && $now['labor_missing'] ? 'Kỳ này chưa lưu đủ chi tiết để tính' : 'Trong lực lượng lao động đã khai trình độ', $trend('trained_rate', true)],
    ];
@endphp
@if ($data['tally'])<p class="text-sm mb-3"><b>Hồ sơ lao động.</b> {{ $data['tally'] }}. Số tổng hợp chỉ gồm hồ sơ đã xác nhận.</p>@endif
@if ($now['estimate'])<p class="text-sm mb-3"><b>{{ \App\Support\OpenPeriodEstimate::label() }}.</b> Áp dụng cho số người lao động, phần còn thiếu và các tỷ lệ của kỳ chưa chốt.</p>@endif
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-5">
    @foreach ($tiles as [$label, $value, $hint, $change])
    <div class="card bg-base-100 shadow-sm border border-base-200 p-4">
        <p class="text-sm text-base-content/70">{{ $label }}</p>
        <p class="{{ mb_strlen($value) > 9 ? 'text-xl' : 'text-3xl' }} font-semibold mt-1">{{ $value }}</p>
        <p class="text-xs text-base-content/70 mt-1">{{ $hint }}</p>
        @if ($change)<p class="text-xs font-medium mt-1">{{ $change }}</p>@endif
    </div>
    @endforeach
</div>

<div class="grid gap-5 lg:grid-cols-2 mb-5">
    <div class="card bg-base-100 shadow-sm border border-base-200 p-4">
        <div class="flex justify-between gap-2"><h2 class="font-semibold">Tiến độ thu thập</h2>@if ($url = $link('backend.collection-progress.index'))<a href="{{ $url }}" class="link text-sm whitespace-nowrap">Xem đơn vị</a>@endif</div>
        <p class="text-xs text-base-content/70">Tính tại thời điểm xem.</p>
        @foreach (['wards' => 'Xã, phường có hồ sơ lao động', 'demands' => 'Doanh nghiệp khai nhu cầu', 'training' => 'Cơ sở đào tạo khai ngành'] as $key => $label)
        @php([$unit, $total] = [$data['progress'][$key], max(1, $data['progress'][$key]['total'])])
        <div class="mt-4">
            <div class="flex justify-between text-sm"><span>{{ $label }}</span><span class="tabular-nums font-medium">{{ $unit[Progress::DONE] + $unit[Progress::PENDING] }}/{{ $unit['total'] }}</span></div>
            <div class="flex gap-0.5 h-2 mt-1 rounded bg-base-200 overflow-hidden" title="{{ $label }}: xong {{ $unit[Progress::DONE] }}, chờ xác nhận {{ $unit[Progress::PENDING] }}, chưa nộp {{ $unit[Progress::MISSING] }}">
                @if ($unit[Progress::DONE])<div class="bg-success" style="width:{{ round($unit[Progress::DONE] / $total * 100, 1) }}%"></div>@endif
                @if ($unit[Progress::PENDING])<div class="bg-warning" style="width:{{ round($unit[Progress::PENDING] / $total * 100, 1) }}%"></div>@endif
            </div>
            <p class="text-xs text-base-content/70 mt-1">Xong {{ $unit[Progress::DONE] }} · Chờ xác nhận {{ $unit[Progress::PENDING] }} · Chưa nộp {{ $unit[Progress::MISSING] }}</p>
        </div>
        @endforeach
    </div>

    <div class="card bg-base-100 shadow-sm border border-base-200 p-4">
        <div class="flex justify-between gap-2"><h2 class="font-semibold">Đặt hàng đào tạo</h2>@if ($url = $link('backend.training-orders.index'))<a href="{{ $url }}" class="link text-sm whitespace-nowrap">Xem theo nghề</a>@endif</div>
        <p class="text-xs text-base-content/70">Số người trong đơn do doanh nghiệp và cơ sở đào tạo khai, tính tại thời điểm xem. File báo cáo ghi số lúc chốt kỳ.</p>
        @php($top = max(1, $now['ordered']))
        @foreach (['ordered' => 'Doanh nghiệp đã đặt', 'taken' => 'Cơ sở đào tạo đã nhận', 'trained' => 'Đã đào tạo xong'] as $key => $label)
        <div class="mt-4" title="{{ $label }}: {{ $number($now[$key]) }} người">
            <div class="flex justify-between text-sm"><span>{{ $label }}</span><span class="tabular-nums font-medium">{{ $number($now[$key]) }}</span></div>
            <div class="h-2 mt-1 rounded bg-base-200 overflow-hidden"><div class="h-2" style="width:{{ round($now[$key] / $top * 100, 1) }}%;background:var(--sd-quota)"></div></div>
        </div>
        @endforeach
        <p class="text-sm mt-4">{{ $data['states']['unordered'] ?? 0 }} nghề chưa có đơn, {{ $data['states']['waiting'] ?? 0 }} nghề có đơn đang chờ cơ sở nhận.</p>
    </div>
</div>

@if ($data['matched'])
@include('backend.supply-demand._table', ['title' => 'Nghề thiếu nhiều nhất', 'column' => 'Nghề', 'rows' => $data['jobs'], 'showEmployed' => false,
    'note' => 'Tối đa 10 nghề, so về số người. Nghề có quá ít người tìm việc bị ẩn số nên không xếp hạng được.'])
@endif

@php($scale = max(1, ...array_map(fn ($row) => max($row['demand'], $row['seeking'] ?? 0), $data['history'])))
<div class="card bg-base-100 shadow-sm border border-base-200 mb-5 overflow-x-auto">
    <div class="px-4 pt-4">
        <h2 class="font-semibold">So sánh giữa các kỳ</h2>
        <p class="text-xs text-base-content/70">Số hồ sơ thay đổi theo mức độ thu thập, nên tăng giảm chưa chắc là biến động của thị trường lao động. Khi so sánh nên xem cả các tỷ lệ.</p>
    </div>
    <table class="table table-sm">
        <thead><tr><th>Kỳ</th><th class="text-right whitespace-normal">Hồ sơ</th>
            <th class="text-right whitespace-normal"><span class="sd-key" style="background:var(--sd-supply)"></span>Đang tìm việc</th>
            <th class="text-right whitespace-normal"><span class="sd-key" style="background:var(--sd-demand)"></span>Cần tuyển</th>
            <th class="w-1/6 min-w-28"><span class="sr-only">Biểu đồ so sánh</span></th>
            <th class="text-right whitespace-normal">Còn thiếu</th><th class="text-right whitespace-normal">Tỷ lệ tìm việc</th><th class="text-right whitespace-normal">Qua đào tạo</th><th class="text-right whitespace-normal">Chỉ tiêu đào tạo</th><th class="text-right whitespace-normal">Đã đào tạo theo đơn</th></tr></thead>
        <tbody>
            @foreach ($data['history'] as $row)
            <tr @class(['font-medium' => $loop->first])>
                <td class="whitespace-nowrap">{{ $row['period']->code }}<p class="text-xs font-normal text-base-content/70">{{ $row['frozen'] ? 'Số đã chốt' : ($row['estimate'] ? '≈ Số tạm tính, làm tròn' : 'Số tạm tính') }}</p></td>
                <td class="text-right tabular-nums">{{ $number($row['total']) }}</td>
                <td class="text-right tabular-nums">{{ $number($row['seeking']) }}</td>
                <td class="text-right tabular-nums">{{ $number($row['demand']) }}</td>
                <td title="{{ $row['period']->code }}: đang tìm việc {{ $row['seeking'] ?? 'đã ẩn' }}, cần tuyển {{ $row['demand'] }}">
                    <div class="sd-bar" style="width:{{ round(($row['seeking'] ?? 0) / $scale * 100, 1) }}%;background:var(--sd-supply)"></div>
                    <div class="sd-bar" style="width:{{ round($row['demand'] / $scale * 100, 1) }}%;background:var(--sd-demand)"></div>
                </td>
                <td class="text-right tabular-nums">{{ $row['shortage'] === null ? '–' : $number($row['shortage']) }}</td>
                <td class="text-right tabular-nums">{{ $row['rate'] === null ? '–' : $rate($row['rate']) }}</td>
                <td class="text-right tabular-nums">{{ $row['trained_rate'] === null ? '–' : $rate($row['trained_rate']) }}</td>
                <td class="text-right tabular-nums">{{ $row['quota'] === null ? '–' : $number($row['quota']) }}</td>
                <td class="text-right tabular-nums">{{ $number($row['trained']) }}</td>
            </tr>
            @endforeach
        </tbody>
    </table>
    @if (! $before)<p class="text-sm text-base-content/70 px-4 pb-4">Chưa có kỳ nào trước đó để so sánh.</p>@endif
</div>

<p class="text-xs text-base-content/70">
    Nhóm dưới {{ config('reporting.min_cell_size') }} người bị ẩn để không lộ danh tính. Dấu "–" là chưa tính được hoặc kỳ đó không lưu số.
    Đây là số vận hành, chưa phải chỉ tiêu HPI chính thức. @if ($url = $link('backend.supply-demand.index'))<a href="{{ $url }}" class="link">Xem bảng cung – cầu đầy đủ</a>@endif
</p>
@endif
@endsection

@extends('layouts.backend')
@section('title', 'Cung – cầu lao động')


@section('content')
@include('backend.supply-demand._styles')
@include('backend.partials.data-process')
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Cung – cầu lao động</h1>
        <p class="text-sm text-base-content/70 mt-0.5">
            {{ $province ? config('reporting.scope_label') : 'Toàn đơn vị' }}@if ($period), {{ $period->name }}@endif
        </p>
    </div>
    @if ($orders = $period ? \App\Support\Navigation::link('backend.training-orders.index', auth()->user(), ['period' => $period->id]) : null)
    <a href="{{ $orders }}" class="btn btn-outline btn-sm">Đặt hàng đào tạo</a>
    @endif
</div>

@if (! $report)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/50">Chưa có kỳ báo cáo nào.</div>
@else
@php
    [$status, $formality] = [$report['status'], $report['formality']];
    $percent = fn (?float $rate) => $rate === null ? 'chưa tính được' : number_format($rate, 1, ',', '.') . '%';
    $tiles   = [
        ['Có hồ sơ', $report['total'], 'Chỉ tính hồ sơ đã xác nhận'],
        ['Đang làm việc', $status['employed'], null],
        ['Đang tìm việc', $status['unemployed'], $report['rate'] === null ? null : $percent($report['rate']) . ' lực lượng lao động'],
        ['Cần tuyển', $report['demand'], 'Đã xác nhận ' . number_format($report['confirmed'], 0, ',', '.')],
    ];
    // Thiếu nhiều lên trước; dòng bị ẩn số không xếp hạng được nên xuống cuối.
    $worst = fn (array $rows) => collect($rows)->sortBy(fn ($row) => $row['gap'] === null ? PHP_INT_MAX : -$row['gap'])->values()->all();
    // Ghi đủ tên và mã của xã, tỉnh; dòng chưa có thông tin nơi ở thì không có mã.
    $provinces = \App\Models\Ward::whereIn('ward_code', array_column($report['wards'], 'key'))->pluck('province_code', 'ward_code');
    $wards     = array_map(fn ($row) => $row + ['codes' => isset($provinces[$row['key']]) ? [$row['key'], $provinces[$row['key']]] : [null, null]], $worst($report['wards']));
    $tabs  = ['jobs' => 'Theo nghề', 'wards' => 'Theo xã, phường', 'skills' => 'Năng lực cần', 'training' => 'Đào tạo', 'people' => 'Người lao động'];
    if ($report['matches'] === null) unset($tabs['skills']);
    if ($report['profile'] === null) unset($tabs['training'], $tabs['people']);
@endphp
@if ($tally)<p class="text-sm text-base-content/70 mb-3">{{ $tally }}</p>@endif
@if ($report['corrections'])
<section class="card bg-base-100 border border-base-200 p-4 mb-5" aria-label="Đính chính">
    <h2 class="font-semibold">Số đã đính chính sau khi chốt</h2>
    <div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Con số</th><th class="text-right">Số gốc</th><th class="text-right">Sau đính chính</th></tr></thead><tbody>
        @foreach ($report['corrections'] as $cell)
        <tr><td>{{ \App\Services\PublishedFigures::label($cell->dimension, $cell->item_key, $cell->metric, $cell->item_name) }}</td>
            <td class="text-right">@include('backend.supply-demand._number', ['n' => $cell->original])</td><td class="text-right font-medium">@include('backend.supply-demand._number', ['n' => $cell->value])</td></tr>
        @endforeach
    </tbody></table></div>
</section>
@endif
<dl class="card bg-base-100 border border-base-200 grid grid-cols-2 lg:grid-cols-4 gap-4 p-4 mb-5">
    @foreach ($tiles as [$label, $value, $hint])
    <div>
        <dt class="text-sm text-base-content/70">{{ $label }}</dt>
        <dd class="text-2xl font-semibold tabular-nums">@include('backend.supply-demand._number', ['n' => $value])</dd>
        @if ($label === 'Đang làm việc')
        <dd class="text-xs text-base-content/70">Chính thức @include('backend.supply-demand._number', ['n' => $formality['formal']]) · Phi chính thức @include('backend.supply-demand._number', ['n' => $formality['informal']])</dd>
        @elseif ($hint)<dd class="text-xs text-base-content/70">{{ $hint }}</dd>@endif
    </div>
    @endforeach
</dl>

{{-- Mỗi mục trả lời một câu hỏi. Mục đang xem được nhớ trong phiên để đổi kỳ không mất chỗ. --}}
<div x-data="{ tab: 'jobs', tabs: {{ \Illuminate\Support\Js::from(array_keys($tabs)) }} }"
     x-init="const saved = sessionStorage.getItem('supply-demand-tab'); if (tabs.includes(saved)) tab = saved; $watch('tab', value => sessionStorage.setItem('supply-demand-tab', value))">
<nav aria-label="Cách xem số liệu" class="tabs tabs-border mb-4 flex-wrap">
    @foreach ($tabs as $key => $label)<button type="button" class="tab" :class="tab === '{{ $key }}' && 'tab-active'" :aria-pressed="tab === '{{ $key }}'" @click="tab = '{{ $key }}'">{{ $label }}</button>@endforeach
</nav>

<div x-show="tab === 'jobs'">
    @if ($report['matches'] === null)
    <p class="text-sm text-base-content/70 mb-3">Kỳ này chốt trước khi hệ thống so khớp theo từng nghề, chỉ xem được theo nhóm nghề.</p>
    @else
    @include('backend.supply-demand._table', ['title' => 'So khớp theo nghề', 'column' => 'Nghề', 'rows' => $worst($report['matches']), 'showEmployed' => false,
        'note' => 'Nghề đang có nhu cầu tuyển. Chỉ so số người, chưa xét trình độ.'])
    @endif
    @include('backend.supply-demand._table', ['title' => 'Theo nhóm nghề', 'column' => 'Nhóm nghề', 'rows' => $worst($report['jobs']), 'note' => 'Người đang tìm việc tính theo nghề muốn làm.'])
</div>

<div x-show="tab === 'wards'" x-cloak>
    @include('backend.supply-demand._table', ['title' => 'So khớp theo xã, phường', 'column' => 'Xã, phường', 'rows' => $wards, 'codeColumns' => ['Mã xã', 'Mã tỉnh'], 'note' => 'Người lao động theo nơi ở, nhu cầu tuyển theo nơi làm việc.'])
</div>

@if ($report['matches'] !== null)
@php
    $skills = array_slice($report['skills'], 0, 15);
    $drafts = count(array_filter($skills, fn ($row) => str_ends_with($row['name'], ' (nháp)')));
    // Cả bảng đều là nháp thì nói một lần ở đầu bảng.
    if ($drafts > 0 && $drafts === count($skills)) {
        $skills = array_map(fn ($row) => ['name' => \Illuminate\Support\Str::chopEnd($row['name'], ' (nháp)')] + $row, $skills);
        $draftNote = ' Bộ chuẩn năng lực chưa được duyệt.';
    }
@endphp
<div x-show="tab === 'skills'" x-cloak>
    @include('backend.supply-demand._compare', ['title' => 'Năng lực được yêu cầu nhiều nhất', 'column' => 'Năng lực', 'rows' => $skills, 'unknown' => '',
        'series' => ['needed' => ['Số người cần tuyển', 'demand'], 'advanced' => ['Từ cấp Thành thạo', 'graduates']],
        'note' => number_format($report['demand_with_skills'], 0, ',', '.') . '/' . number_format($report['demand'], 0, ',', '.') . ' người cần tuyển có khai năng lực, một người có thể tính ở nhiều năng lực.' . ($draftNote ?? '')])
</div>
@endif

@if ($report['profile'] !== null)
@php
    $trainingNote = $report['offerings'] === null ? 'Số do cơ sở đào tạo tự khai, chưa qua xác nhận.' : "Chỉ tính ngành đào tạo đã xác nhận ({$report['offerings_confirmed']}/{$report['offerings']} ngành).";
    $basis        = $report['labor_force'] ? ' (trong lực lượng lao động đã khai)' : '. Kỳ này chưa lưu đủ chi tiết để tính.';
    // Trình độ và kỹ năng số chia trên lực lượng lao động; ẩn một trong hai nhóm thì không có tổng.
    $labor        = fn () => ! $report['labor_force'] ? $report['total'] : ($status['employed'] === null || $status['unemployed'] === null ? null : $status['employed'] + $status['unemployed']);
    $names        = fn (array $cases) => array_combine(array_column($cases, 'value'), array_map(fn ($case) => $case->label(), $cases));
    $groups       = [
        'qualification' => ['Trình độ chuyên môn', $names(\App\Enums\QualificationLevel::cases()), 'Qua đào tạo ' . $percent($report['trained_rate']) . ' · Có bằng cấp, chứng chỉ ' . $percent($report['certified_rate']) . $basis, $labor],
        'digital'       => ['Kỹ năng số', $names(\App\Enums\DigitalSkillLevel::cases()), 'Từ mức cơ bản ' . $percent($report['digital_rate']) . ($report['labor_force'] ? ' (trong lực lượng lao động đã khai)' : ''), $labor],
        'skilled'       => ['Có tay nghề nhưng không có văn bằng', ['yes' => 'Có tay nghề, không văn bằng', 'no' => 'Còn lại'], 'Từ ' . config('reporting.skilled_min_years') . ' năm làm nghề. Không tính vào số có bằng cấp.', null],
        'gender'        => ['Giới tính', $names(\App\Enums\Gender::cases()), null, null],
        'area'          => ['Nơi ở', $names(\App\Enums\AreaType::cases()), null, null],
        'insurance'     => ['Bảo hiểm xã hội', $names(\App\Enums\SocialInsurance::cases()), null, null],
        'wants'         => ['Nhu cầu học nghề', ['yes' => 'Có nhu cầu', 'no' => 'Không có nhu cầu'], null, null],
    ];
@endphp
<div x-show="tab === 'training'" x-cloak>
    @include('backend.supply-demand._compare', ['title' => 'Cần tuyển và đào tạo, theo nhóm nghề', 'column' => 'Nhóm nghề', 'rows' => $report['training_jobs'], 'unknown' => 'Ngành chưa gắn nghề',
        'series' => ['confirmed' => ['Cần tuyển, đã xác nhận', 'demand'], 'quota' => ['Chỉ tiêu tuyển sinh', 'quota'], 'graduates' => ['Tốt nghiệp trong kỳ', 'graduates']], 'note' => $trainingNote])
    @include('backend.supply-demand._compare', ['title' => 'Nhu cầu học nghề và chỉ tiêu, theo lĩnh vực', 'column' => 'Lĩnh vực', 'rows' => $report['training_fields'], 'unknown' => 'Chưa chọn nghề muốn học',
        'series' => ['wants' => ['Người muốn học', 'supply'], 'quota' => ['Chỉ tiêu tuyển sinh', 'quota']], 'note' => 'Từ sơ cấp đến cao đẳng.'])
</div>

<div x-show="tab === 'people'" x-cloak class="lg:columns-2 gap-5">
    @foreach ($groups as $key => [$title, $labels, $about, $of])
    @continue($report['profile'][$key] === null)
    <div class="break-inside-avoid pb-5">@include('backend.supply-demand._distribution', ['title' => $title, 'counts' => $report['profile'][$key], 'names' => $labels, 'note' => $about, 'of' => $of])</div>
    @endforeach
</div>
@else
<p class="text-sm text-base-content/70 mb-5">Kỳ này chốt trước khi hệ thống lưu số về người lao động và đào tạo nên không có hai phần đó.</p>
@endif
</div>

<p class="text-xs text-base-content/70">
    "Ẩn": nhóm dưới {{ config('reporting.min_cell_size') }} người, hoặc nhóm có thể suy ra nhóm đó.
    {{ $report['frozen'] ? 'Số đã lưu lúc chốt kỳ ' . $period->locked_at->format('d/m/Y H:i') . '.' : ($report['estimate'] ? 'Số cần tuyển và chỉ tiêu không làm tròn.' : '') }}
    Đây là số vận hành, chưa phải chỉ tiêu HPI chính thức.@if ($url = \App\Support\Navigation::link('backend.indicators.index', auth()->user(), ['period' => $period->id])) <a href="{{ $url }}" class="link">Xem chỉ số</a>@endif
</p>
@endif
@endsection

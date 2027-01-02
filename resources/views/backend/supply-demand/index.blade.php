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
    $tiles = [
        ['Người lao động có hồ sơ', $report['total'], $report['frozen'] ? 'Đã xác nhận, tính tại lúc chốt kỳ' : 'Đã xác nhận, đang đồng ý cho xử lý dữ liệu'],
        ['Đang làm việc', $status['employed'], null],
        ['Đang tìm việc', $status['unemployed'], $report['rate'] === null ? null : 'Chiếm ' . number_format($report['rate'], 1, ',', '.') . '% số người làm việc và tìm việc'],
        ['Cần tuyển', $report['demand'], 'Đã xác nhận ' . number_format($report['confirmed'], 0, ',', '.')],
    ];
@endphp
@if ($tally)<p class="text-sm mb-3"><b>Hồ sơ lao động.</b> {{ $tally }}. Số tổng hợp chỉ gồm hồ sơ đã xác nhận.</p>@endif
@if ($report['estimate'])<p class="text-sm mb-3"><b>{{ \App\Support\OpenPeriodEstimate::label() }}.</b> Kỳ chưa chốt nên mọi số người lao động trên trang này đều làm tròn, tỷ lệ và chênh lệch tính từ số đã làm tròn. Số cần tuyển và chỉ tiêu do tổ chức khai giữ nguyên.</p>@endif
@if ($report['corrections'])
<section class="card bg-base-100 border border-base-200 p-5 mb-5" aria-label="Đính chính">
    <h2 class="font-semibold">Số đã đính chính sau khi chốt</h2>
    <p class="text-sm text-base-content/70 mb-3">Các bảng bên dưới dùng số sau đính chính.</p>
    <div class="overflow-x-auto"><table class="table table-sm"><thead><tr><th>Con số</th><th class="text-right">Số gốc</th><th class="text-right">Sau đính chính</th></tr></thead><tbody>
        @foreach ($report['corrections'] as $cell)
        <tr><td>{{ \App\Services\PublishedFigures::label($cell->dimension, $cell->item_key, $cell->metric, $cell->item_name) }}</td>
            <td class="text-right">@include('backend.supply-demand._number', ['n' => $cell->original])</td><td class="text-right font-medium">@include('backend.supply-demand._number', ['n' => $cell->value])</td></tr>
        @endforeach
    </tbody></table></div>
</section>
@endif
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 mb-5">
    @foreach ($tiles as [$label, $value, $hint])
    <div class="card bg-base-100 shadow-sm border border-base-200 p-4">
        <p class="text-sm text-base-content/60">{{ $label }}</p>
        <p class="text-3xl font-semibold mt-1">@include('backend.supply-demand._number', ['n' => $value])</p>
        @if ($label === 'Đang làm việc')
        <p class="text-xs text-base-content/60 mt-1">Chính thức @include('backend.supply-demand._number', ['n' => $formality['formal']]) · Phi chính thức @include('backend.supply-demand._number', ['n' => $formality['informal']])</p>
        @elseif ($hint)<p class="text-xs text-base-content/60 mt-1">{{ $hint }}</p>@endif
    </div>
    @endforeach
</div>

@if ($report['profile'] === null)
<div class="alert py-2 px-4 mb-5 text-sm">Kỳ này chốt trước khi hệ thống lưu số về trình độ, kỹ năng số, BHXH và đào tạo nên không có các phần đó.</div>
@else
@php
    $percent = fn (?float $rate) => $rate === null ? 'chưa tính được' : number_format($rate, 1, ',', '.') . '%';
    $basis   = ! $report['labor_force'] ? '. Kỳ này chốt trước khi lưu riêng số của lực lượng lao động nên chưa lưu đủ chi tiết để tính.' : ' (trong lực lượng lao động đã khai). Chỉ gồm người đang làm việc hoặc đang tìm việc.';
    // Trình độ và kỹ năng số chia trên lực lượng lao động; ẩn một trong hai nhóm thì không có tổng.
    $labor   = fn () => ! $report['labor_force'] ? $report['total'] : ($status['employed'] === null || $status['unemployed'] === null ? null : $status['employed'] + $status['unemployed']);
    $names   = fn (array $cases) => array_combine(array_column($cases, 'value'), array_map(fn ($case) => $case->label(), $cases));
@endphp
<div class="grid gap-5 lg:grid-cols-2 mb-5">
    @include('backend.supply-demand._distribution', ['title' => 'Trình độ chuyên môn', 'of' => $labor, 'counts' => $report['profile']['qualification'], 'names' => $names(\App\Enums\QualificationLevel::cases()),
        'note' => 'Qua đào tạo ' . $percent($report['trained_rate']) . ' · Có bằng cấp, chứng chỉ ' . $percent($report['certified_rate']) . $basis])
    <div class="grid gap-5">
        @foreach (['gender' => ['Giới tính', $names(\App\Enums\Gender::cases()), null], 'area' => ['Địa bàn nơi ở', $names(\App\Enums\AreaType::cases()), 'Theo phân loại thành thị, nông thôn của xã, phường lúc gửi duyệt kỳ.'],
            'skilled' => ['Có tay nghề nhưng không có văn bằng', ['yes' => 'Có tay nghề, không văn bằng', 'no' => 'Còn lại'], 'Tính riêng, không cộng vào số người có bằng cấp. Từ ' . config('reporting.skilled_min_years') . ' năm làm nghề.']] as $key => [$title, $labels, $about])
        @if ($report['profile'][$key] !== null)@include('backend.supply-demand._distribution', ['title' => $title, 'counts' => $report['profile'][$key], 'names' => $labels, 'note' => $about])@endif
        @endforeach
        @include('backend.supply-demand._distribution', ['title' => 'Kỹ năng số', 'of' => $labor, 'counts' => $report['profile']['digital'], 'names' => $names(\App\Enums\DigitalSkillLevel::cases()), 'note' => 'Người lao động tự khai. Từ mức cơ bản ' . $percent($report['digital_rate']) . ($report['labor_force'] ? ' lực lượng lao động đã khai.' : '.')])
        @include('backend.supply-demand._distribution', ['title' => 'Bảo hiểm xã hội', 'counts' => $report['profile']['insurance'], 'names' => $names(\App\Enums\SocialInsurance::cases()), 'note' => null])
        @include('backend.supply-demand._distribution', ['title' => 'Nhu cầu học nghề', 'counts' => $report['profile']['wants'], 'names' => ['yes' => 'Có nhu cầu', 'no' => 'Không có nhu cầu'], 'note' => null])
    </div>
</div>
@endif

@include('backend.supply-demand._table', ['title' => 'Theo nhóm nghề', 'column' => 'Nhóm nghề', 'rows' => $report['jobs'],
    'note' => 'Nhóm nghề cấp 2. Người đang tìm việc tính theo nghề họ muốn làm.'])
@if ($report['matches'] === null)
<div class="alert py-2 px-4 mb-5 text-sm">Kỳ này chốt trước khi hệ thống so khớp theo từng nghề nên không có phần đó.</div>
@else
@include('backend.supply-demand._table', ['title' => 'So khớp theo nghề', 'column' => 'Nghề', 'rows' => $report['matches'], 'showEmployed' => false,
    'note' => 'Chỉ gồm nghề cấp 4 đang có nhu cầu tuyển. So về số người, chưa xét trình độ hay năng lực của người tìm việc.'])
@include('backend.supply-demand._compare', ['title' => 'Năng lực được yêu cầu nhiều nhất', 'column' => 'Năng lực', 'rows' => array_slice($report['skills'], 0, 15), 'unknown' => '',
    'series' => ['needed' => ['Số người cần tuyển', 'demand'], 'advanced' => ['Yêu cầu từ cấp Thành thạo', 'graduates']],
    'note' => number_format($report['demand_with_skills'], 0, ',', '.') . '/' . number_format($report['demand'], 0, ',', '.') . ' người cần tuyển có khai năng lực yêu cầu. Một người có thể tính ở nhiều năng lực. "Nháp" là bộ chuẩn chưa được duyệt.'])
@endif
@if ($report['profile'] !== null)
@php($trainingNote = $report['offerings'] === null ? 'Chỉ tiêu và số tốt nghiệp do cơ sở đào tạo tự khai, chưa qua xác nhận.' : "Chỉ tính ngành đào tạo đã xác nhận ({$report['offerings_confirmed']}/{$report['offerings']} ngành).")
@include('backend.supply-demand._compare', ['title' => 'Nhu cầu đã xác nhận và đào tạo, theo nhóm nghề', 'column' => 'Nhóm nghề', 'rows' => $report['training_jobs'], 'unknown' => 'Ngành chưa gắn nghề',
    'series' => ['confirmed' => ['Cần tuyển, đã xác nhận', 'demand'], 'quota' => ['Chỉ tiêu tuyển sinh', 'quota'], 'graduates' => ['Tốt nghiệp trong kỳ', 'graduates']],
    'note' => $trainingNote . ' Mỗi ngành chỉ tính vào một nghề chính.'])
@include('backend.supply-demand._compare', ['title' => 'Nhu cầu học nghề và chỉ tiêu, theo lĩnh vực đào tạo', 'column' => 'Lĩnh vực', 'rows' => $report['training_fields'], 'unknown' => 'Chưa chọn nghề muốn học',
    'series' => ['wants' => ['Người muốn học', 'supply'], 'quota' => ['Chỉ tiêu tuyển sinh', 'quota']],
    'note' => 'Từ sơ cấp đến cao đẳng. ' . $trainingNote])
@endif

@include('backend.supply-demand._table', ['title' => 'So khớp theo xã, phường', 'column' => 'Xã, phường', 'rows' => $report['wards'],
    'note' => 'Người lao động tính theo nơi ở, nhu cầu tuyển tính theo nơi làm việc.'])

<p class="text-xs text-base-content/60">
    Nhóm dưới {{ config('reporting.min_cell_size') }} người bị ẩn để không lộ danh tính; đôi khi ẩn thêm nhóm khác để không suy ngược được.
    {{ $report['frozen']
        ? 'Số đã lưu lúc chốt kỳ ' . $period->locked_at->format('d/m/Y H:i') . ' và không đổi, kể cả khi có người rút đồng ý sau đó.'
        : 'Số người tính tại thời điểm xem, nên giảm khi có người rút đồng ý.' }}
    Đây là số vận hành, chưa phải chỉ tiêu HPI chính thức.@if ($url = \App\Support\Navigation::link('backend.indicators.index', auth()->user(), ['period' => $period->id])) <a href="{{ $url }}" class="link">Xem các chỉ số và công thức</a>@endif
</p>
@endif
@endsection

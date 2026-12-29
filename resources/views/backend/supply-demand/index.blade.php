@extends('layouts.backend')
@section('title', 'Cung – cầu lao động')

@push('styles')
<style>
    :root { --sd-supply: #257de0; --sd-demand: #f47230; --sd-quota: #00b894; --sd-graduates: #6a4ce2; }
    [data-theme="dark"] { --sd-supply: #338ced; --sd-demand: #e76624; --sd-quota: #00a888; --sd-graduates: #9887ef; }
    .sd-key { display: inline-block; width: 10px; height: 10px; border-radius: 2px; margin-right: 6px; }
    .sd-bar { height: 8px; border-radius: 0 4px 4px 0; }
    .sd-bar + .sd-bar { margin-top: 2px; }
</style>
@endpush

@section('content')
@include('backend.partials.data-process')
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Cung – cầu lao động</h1>
        <p class="text-sm text-base-content/50 mt-0.5">
            {{ $province ? 'Toàn tỉnh' : 'Trong phạm vi tổ chức của bạn' }}@if ($period) · {{ $period->name }} · <span class="badge badge-sm whitespace-nowrap {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span>@endif
        </p>
    </div>
    @if ($periods->isNotEmpty())
    <form method="GET" class="flex items-end gap-2">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }}</option>@endforeach
            </select></label>
        <noscript><button class="btn btn-sm">Xem</button></noscript>
    </form>
    @endif
</div>

@if (! $report)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/50">Chưa có kỳ báo cáo nào.</div>
@else
@php
    [$status, $formality] = [$report['status'], $report['formality']];
    $tiles = [
        ['Người lao động có hồ sơ', $report['total'], $report['frozen'] ? 'Đã đồng ý, tính tại lúc chốt kỳ' : 'Đang đồng ý cho xử lý dữ liệu'],
        ['Đang làm việc', $status['employed'], null],
        ['Đang tìm việc', $status['unemployed'], $report['rate'] === null ? null : 'Chiếm ' . number_format($report['rate'], 1, ',', '.') . '% số người làm việc và tìm việc'],
        ['Cần tuyển', $report['demand'], 'Đã xác nhận ' . number_format($report['confirmed'], 0, ',', '.')],
    ];
@endphp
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
    $names   = fn (array $cases) => array_combine(array_column($cases, 'value'), array_map(fn ($case) => $case->label(), $cases));
@endphp
<div class="grid gap-5 lg:grid-cols-2 mb-5">
    @include('backend.supply-demand._distribution', ['title' => 'Trình độ chuyên môn', 'counts' => $report['profile']['qualification'], 'names' => $names(\App\Enums\QualificationLevel::cases()),
        'note' => 'Qua đào tạo ' . $percent($report['trained_rate']) . ' · Có bằng cấp, chứng chỉ ' . $percent($report['certified_rate']) . ' (trong số người đã khai trình độ)'])
    <div class="grid gap-5">
        @include('backend.supply-demand._distribution', ['title' => 'Kỹ năng số', 'counts' => $report['profile']['digital'], 'names' => $names(\App\Enums\DigitalSkillLevel::cases()), 'note' => 'Người lao động tự khai.'])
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
    'series' => ['needed' => ['Số người cần tuyển', 'demand'], 'advanced' => ['Yêu cầu từ L3', 'graduates']],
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
    Đây là số vận hành, chưa phải chỉ tiêu HPI chính thức.
</p>
@endif
@endsection

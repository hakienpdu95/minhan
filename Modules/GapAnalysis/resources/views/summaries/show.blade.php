@extends('layouts.backend')
@section('title', 'Tổng hợp khoảng cách')
@section('crumb', "{$summary->jobPosition->name} v{$summary->version_no}")

@section('content')
@php
    use Illuminate\Support\HtmlString;
    use Illuminate\Support\Str;
    $final  = $summary->isFinalized();
    $hidden = new HtmlString('<span class="text-base-content/70 font-normal" title="Ẩn vì ít người">Ẩn</span>');
    $cell   = fn (?int $n) => $n === null ? $hidden : ($n === 0 ? new HtmlString('<span class="text-base-content/70 font-normal">0</span>') : number_format($n, 0, ',', '.'));
    // Ba cột đầu chia tiếp theo cấp: [cột, thuộc cột đó khi cấp nằm trong khoảng].
    $states = [
        'below_min'           => ['Dưới tối thiểu', fn (array $row, int $level) => $level < $row['min_level']],
        'at_min_below_target' => ['Đạt tối thiểu', fn (array $row, int $level) => $level >= $row['min_level'] && $level < $row['target_level']],
        'meets_target'        => ['Đạt mục tiêu', fn (array $row, int $level) => $level >= $row['target_level']],
    ];
    $levelName = fn (int $level) => \Modules\CompetencyFramework\Enums\ProficiencyScale::text($level);
    $rows      = collect($table['rows'])->sortByDesc(fn (array $row) => $row['needs'] ?? 0)->values();
    $lacking   = $rows->filter(fn (array $row) => $row['needs'] > 0);
    $left      = $quotas ? collect($quotas)->sum('left') : 0;
    $ordered   = $quotas ? collect($quotas)->sum(fn (array $quota) => $quota['open'] + $quota['trained']) : 0;
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-4">
    <div>
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h1 class="text-2xl font-bold text-base-content">{{ $summary->jobPosition->name }}</h1>
            <span class="badge whitespace-nowrap {{ $current ? ($stale ? 'badge-warning' : 'badge-success') : ($final ? 'badge-ghost' : 'badge-warning') }}">{{ $final ? ($current ? ($stale ? 'Cần lập lại' : 'Đã chốt') : 'Bản cũ') : 'Chờ chốt' }}</span>
        </div>
        <p class="text-sm text-base-content/70 mt-1">{{ $summary->organization->name }} · Bản v{{ $summary->version_no }}, {{ $final ? "chốt {$summary->finalized_at->format('d/m/Y H:i')} bởi {$summary->finalizer->name}" : "{$summary->creator->name} lập" }} · Khung {{ $summary->framework->code }} {{ $summary->framework->version }}</p>
        @if ($versions->count() > 1)
        <nav class="flex flex-wrap gap-x-3 text-sm mt-1" aria-label="Các bản của vị trí này"><span class="text-base-content/70">Các bản:</span>
            @foreach ($versions as $version)
            @if ($version->id === $summary->id)<strong aria-current="page">v{{ $version->version_no }}</strong>@else<a class="link" href="{{ route('backend.gap-summaries.show', $version) }}">v{{ $version->version_no }}{{ $version->isFinalized() ? '' : ' (chờ chốt)' }}</a>@endif
            @endforeach
        </nav>
        @endif
    </div>
    <div class="flex flex-wrap gap-2">
        @if ($canOrder && $left > 0)<a href="{{ route('backend.training-orders.upskilling.create', ['summary' => $summary->id]) }}" class="btn btn-primary btn-sm">Đặt đào tạo nâng cao</a>@endif
        @if ($real && ! $final)
        <form method="POST" action="{{ route('backend.gap-summaries.destroy', $summary) }}" onsubmit="return confirm('Xóa bản nháp này?')">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm text-error">Xóa nháp</button></form>
        <form method="POST" action="{{ route('backend.gap-summaries.finalize', $summary) }}" onsubmit="return confirm('Chốt rồi không sửa được. Chốt bản này?')">@csrf<button class="btn btn-primary btn-sm">Chốt bản này</button></form>
        @endif
    </div>
</div>

@foreach ($errors->all() as $error)<div role="alert" class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach
@if ($stale)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm flex flex-wrap items-center justify-between gap-2">
    <span>{{ $stale }} Lập bản mới để đặt thêm đơn.</span>
    @if ($draft)<a href="{{ route('backend.gap-summaries.show', $draft) }}" class="btn btn-primary btn-sm">Mở bản nháp mới</a>
    @else<form method="POST" action="{{ route('backend.gap-summaries.store') }}">@csrf<input type="hidden" name="job_position_id" value="{{ $summary->job_position_id }}"><button class="btn btn-primary btn-sm">Lập bản tổng hợp mới</button></form>@endif
</div>
@elseif (! $final)
<div class="alert alert-warning py-3 px-4 mb-4 text-sm">Kiểm tra số liệu rồi chốt để đặt đào tạo. Lúc chốt, hệ thống đếm lại lần cuối.</div>
@endif

<section class="card bg-base-100 border border-base-200" aria-labelledby="result">
    <div class="flex flex-wrap items-start justify-between gap-3 p-5 pb-3">
        <div>
            <h2 id="result" class="text-lg font-semibold">
                @if ($table['masked'])Kết quả theo năng lực
                @elseif ($lacking->isEmpty())Không có ai cần đào tạo
                @else{{ $lacking->count() }}/{{ $rows->count() }} năng lực có người cần đào tạo
                @endif
            </h2>
            <p class="text-sm text-base-content/70 mt-0.5">{{ $table['people'] === null ? 'Số người bị ẩn' : "{$table['people']} người" }} giữ vị trí và đã đồng ý dùng Bản sao số.{{ $ordered && $left === 0 ? ' Đã đặt đủ.' : '' }}
                @if ($table['masked'])Nhóm dưới {{ $min }} người và một số ô liên quan bị ẩn.@endif</p>
        </div>
        @if ($real && $final)
        <nav class="join" aria-label="Cách xem số liệu">
            <a href="{{ route('backend.gap-summaries.show', $summary) }}" class="btn btn-sm join-item {{ $published ? 'btn-outline' : 'btn-neutral' }}" @unless ($published) aria-current="true" @endunless>Số thật</a>
            <a href="{{ route('backend.gap-summaries.show', [$summary, 'published' => 1]) }}" class="btn btn-sm join-item {{ $published ? 'btn-neutral' : 'btn-outline' }}" @if ($published) aria-current="true" @endif>Người ngoài đơn vị thấy</a>
        </nav>
        @endif
    </div>
    <div class="overflow-x-auto">
    <table class="table">
        <thead>
            <tr><th>Năng lực</th><th class="text-right whitespace-nowrap">Cần đào tạo</th>@if ($quotas)<th class="text-right whitespace-nowrap">Còn đặt được</th>@endif
                @foreach ($states as [$label])<th class="text-right whitespace-nowrap">{{ $label }}</th>@endforeach
                <th class="text-right whitespace-nowrap">Chưa kết luận</th></tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
            <tr class="align-top">
                <td class="min-w-56"><span class="{{ $row['needs'] === 0 ? '' : 'font-semibold' }}">{{ Str::after($row['competency'], ' – ') }}</span>
                    <span class="block text-xs text-base-content/70">Tối thiểu {{ $levelName($row['min_level']) }}, mục tiêu {{ $levelName($row['target_level']) }}</span></td>
                <td class="text-right tabular-nums text-base font-bold">@if ($row['needs'] === null)<span class="text-sm text-base-content/70 font-normal" title="Có ô thành phần bị ẩn">Ẩn</span>@else{{ $cell($row['needs']) }}@endif</td>
                @if ($quotas)
                @php $quota = $quotas[$row['competency_id']]; @endphp
                <td class="text-right tabular-nums text-base font-bold">{{ $cell($quota['left']) }}
                    @if ($quota['open'])<span class="block text-xs text-base-content/70 font-normal whitespace-nowrap">{{ $quota['open'] }} đang đặt</span>@endif
                    @if ($quota['trained'])<span class="block text-xs text-base-content/70 font-normal whitespace-nowrap">{{ $quota['trained'] }} chờ đánh giá lại</span>@endif</td>
                @endif
                @foreach ($states as $column => [$label, $within])
                @php
                    $count = $row['columns'][$column];
                    // Cột bị ẩn thì không kê từng cấp; cấp không có ai thì bỏ qua.
                    $parts = $count ? array_filter($row['levels'], fn ($people, $level) => $within($row, $level) && $people !== 0, ARRAY_FILTER_USE_BOTH) : [];
                @endphp
                <td class="text-right tabular-nums">{{ $cell($count) }}
                    @foreach ($parts as $level => $people)<span class="block text-xs text-base-content/70 whitespace-nowrap">{{ $levelName($level) }}@if (count($parts) > 1 || $people === null): {{ $people ?? $hidden }}@endif</span>@endforeach</td>
                @endforeach
                <td class="text-right tabular-nums">
                    @php $open = array_filter(['chưa đủ dữ liệu' => $row['columns']['insufficient_data'], 'cần xác minh lại' => $row['columns']['needs_reverification']], fn ($people) => $people !== 0); @endphp
                    @forelse ($open as $why => $people)<span class="block whitespace-nowrap">{{ $cell($people) }} <span class="text-xs text-base-content/70">{{ $why }}</span></span>@empty{{ $cell(0) }}@endforelse
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
    </div>
</section>
@endsection

@extends('layouts.backend')
@section('title', 'Tiến độ thu thập')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Services\CollectionProgress as Progress;
    $labels = [
        'wards'    => ['Hồ sơ lao động', 'xã đã có hồ sơ', 'Xã, phường', 'Cán bộ phụ trách'],
        'demands'  => ['Nhu cầu tuyển dụng', 'tổ chức đã khai', 'Tổ chức', 'Số liệu'],
        'training' => ['Dữ liệu đào tạo', 'cơ sở đã khai', 'Cơ sở đào tạo', 'Số liệu'],
    ];
    $states = [Progress::MISSING => ['Chưa nộp', 'badge-error'], Progress::PENDING => ['Chờ xác nhận', 'badge-warning'], Progress::DONE => [$stream === 'wards' ? 'Đã có' : 'Đã xác nhận', 'badge-success']];
    if ($stream === 'wards') unset($states[Progress::PENDING]); // hồ sơ lao động không có bước xác nhận
    $page = fn (array $query) => route('backend.collection-progress.index', array_filter(['period' => $period?->id, 'stream' => $stream, 'state' => $state, ...$query]));
@endphp
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tiến độ thu thập</h1>
        <p class="text-sm text-base-content/60 mt-0.5">Xã và tổ chức nào đã nộp số liệu trong kỳ, toàn tỉnh.</p>
    </div>
    @if ($period)
    <form method="GET"><input type="hidden" name="stream" value="{{ $stream }}">
        <label class="flex flex-col"><span class="label-text text-xs font-medium mb-1">Kỳ báo cáo</span>
            <select name="period" class="select select-bordered select-sm" onchange="this.form.submit()">
                @foreach ($periods as $item)<option value="{{ $item->id }}" @selected($item->is($period))>{{ $item->code }} ({{ $item->status->label() }})</option>@endforeach
            </select></label>
    </form>
    @endif
</div>

@if (! $period)
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/60">Chưa có kỳ báo cáo nào.</div>
@else
<nav aria-label="Luồng số liệu" class="grid gap-3 md:grid-cols-3 mb-5">
    @foreach ($labels as $key => [$title, $unit])
    @php([$total, $missing] = [$counts[$key]['total'], $counts[$key][Progress::MISSING] ?? 0])
    <a href="{{ $page(['stream' => $key, 'state' => null]) }}" @if ($key === $stream) aria-current="page" @endif
       class="card bg-base-100 shadow-sm border p-4 hover:border-primary {{ $key === $stream ? 'border-primary' : 'border-base-200' }}">
        <span class="text-sm font-medium">{{ $title }}</span>
        <span class="my-1"><b class="text-2xl">{{ $total - $missing }}/{{ $total }}</b> <span class="text-sm text-base-content/60">{{ $unit }}</span></span>
        <progress class="progress progress-primary h-1.5" value="{{ $total - $missing }}" max="{{ max($total, 1) }}" aria-label="{{ $title }}"></progress>
    </a>
    @endforeach
</nav>

<nav aria-label="Lọc theo trạng thái" class="flex flex-wrap gap-2 mb-3">
    <a href="{{ $page(['state' => null]) }}" @if (! $state) aria-current="true" @endif class="btn btn-xs {{ $state ? 'btn-ghost' : 'btn-neutral' }}">Tất cả ({{ $counts[$stream]['total'] }})</a>
    @foreach ($states as $key => [$label])<a href="{{ $page(['state' => $key]) }}" @if ($state === $key) aria-current="true" @endif class="btn btn-xs {{ $state === $key ? 'btn-neutral' : 'btn-ghost' }}">{{ $label }} ({{ $counts[$stream][$key] ?? 0 }})</a>@endforeach
</nav>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>{{ $labels[$stream][2] }}</th><th>{{ $labels[$stream][3] }}</th><th>Trạng thái</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
            <tr><td>{{ $row['name'] }}</td><td class="text-base-content/70">{{ $row['detail'] }}</td>
                <td><span class="badge badge-sm whitespace-nowrap {{ $states[$row['state']][1] }}">{{ $states[$row['state']][0] }}</span></td></tr>
            @empty
            <tr><td colspan="3" class="text-center text-base-content/60 py-8">{{ $counts[$stream]['total'] ? 'Không có mục nào ở trạng thái này.' : 'Chưa có tổ chức nào có tài khoản nhập liệu.' }}</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
<p class="text-xs text-base-content/60 mt-3">
    {{ $stream === 'wards'
        ? 'Chỉ hiện xã đã có hay chưa có hồ sơ của người đang đồng ý, không hiện số người.'
        : 'Gồm tổ chức có tài khoản nhập liệu đang hoạt động và tổ chức đã có số liệu, vì chưa có danh sách đơn vị phải nộp chính thức.' }}
</p>
@endif
@endsection

@extends('layouts.backend')
@section('title', $period->name)

@section('crumb', $period->name)

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\ReportingPeriodStatus as Status;
    use App\Support\Navigation;
    $me      = auth()->user();
    $format  = fn ($n) => $n === null ? '–' : number_format((int) $n, 0, ',', '.');
    $locked  = $period->status === Status::Locked;
    $report  = Navigation::link('backend.executive-dashboard.index', $me, ['period' => $period->id]);
    $view    = $report ?? Navigation::link('backend.supply-demand.index', $me, ['period' => $period->id]);
    $pending = $period->status === Status::Pending;
    $todo    = array_merge(...array_column($rows, 'todo'));
    $lacking = array_filter(array_map(fn ($row) => $row['expected'] > $row['submitted'] ? $format($row['expected'] - $row['submitted']) . " {$row['unit']} chưa nộp" : null, $rows));
    $issues  = [...$lacking, ...$todo];
    $ask     = fn (string $question) => ($issues ? "{$period->name} còn thiếu hoặc cần xem lại:\n- " . implode("\n- ", $issues) . "\n\n" : '') . $question;
@endphp
@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div class="min-w-0">
        <h1 class="text-2xl font-bold flex flex-wrap items-center gap-2">{{ $period->name }} <span class="badge badge-sm {{ $period->status->badgeClass() }}">{{ $period->status->label() }}</span></h1>
        <p class="text-sm text-base-content/70 mt-1">{{ $period->starts_on->format('d/m/Y') }} – {{ $period->ends_on->format('d/m/Y') }} · mã <span class="font-mono">{{ $period->code }}</span></p>
        <p class="text-sm mt-1">{{ $note }}</p>
        @if (! $locked && ! $pending && $me->can('reporting_period.submit'))
        <form method="POST" action="{{ route('backend.reporting-periods.due', $period) }}" class="flex flex-wrap items-end gap-2 mt-2">@csrf @method('PUT')
            <label class="flex flex-col w-40"><span class="text-xs font-medium mb-1">Hạn các đơn vị nộp</span><input name="due_on" value="{{ $period->due_on?->toDateString() }}" class="input input-bordered input-sm w-full fp-init"></label>
            <button class="btn btn-outline btn-sm">Lưu hạn</button>
        </form>
        @elseif ($period->due_on)<p class="text-sm mt-1">Hạn các đơn vị nộp: {{ $period->due_on->format('d/m/Y') }}</p>@endif
    </div>
    <div class="flex flex-wrap items-center gap-2">
        @if ($locked)
        @if ($view)<a href="{{ $view }}" class="btn btn-primary btn-sm">Xem số liệu</a>@endif
        @if ($report)
        <a href="{{ route('backend.executive-dashboard.export', [$period, 'xlsx']) }}" class="btn btn-outline btn-sm">Tải Excel</a>
        <a href="{{ route('backend.executive-dashboard.export', [$period, 'pdf']) }}" class="btn btn-outline btn-sm">Tải PDF</a>
        @endif
        @elseif (! $pending)
        @can('reporting_period.submit')
        <form method="POST" action="{{ route('backend.reporting-periods.submit', $period) }}" onsubmit="return confirm(@js($ask('Gửi duyệt? Trong lúc chờ duyệt sẽ không sửa được số liệu.')))">@csrf<button class="btn btn-primary btn-sm">Gửi duyệt</button></form>
        @else
        <span class="text-sm text-base-content/70">Chưa gửi duyệt</span>
        @endcan
        @elsecan('reporting_period.approve')
        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('return-{{ $period->id }}').showModal()">Trả lại</button>
        @if ($period->submitted_by !== $me->id)
        <form method="POST" action="{{ route('backend.reporting-periods.approve', $period) }}" onsubmit="return confirm(@js($ask('Duyệt và chốt? Số liệu sẽ được lưu cố định, không mở lại được.')))">@csrf<button class="btn btn-primary btn-sm">Duyệt chốt</button></form>
        @else
        <span class="text-sm text-base-content/70">Bạn là người gửi nên người khác phải duyệt</span>
        @endif
        @endif
    </div>
</div>
@if ($period->returned_at)
<div class="alert alert-warning py-2 px-4 mb-4 text-sm">Bị trả lại ngày {{ $period->returned_at->format('d/m/Y') }}: {{ $period->returned_reason }}</div>
@endif

@if ($locked)
<dl class="grid gap-4 sm:grid-cols-3">
    @foreach (['total' => ['Người lao động', 'có hồ sơ và đồng ý cho dùng số liệu'], 'demand' => ['Người cần tuyển', 'theo nhu cầu của doanh nghiệp'], 'offerings_confirmed' => ['Ngành đào tạo', 'đã được xác nhận']] as $key => [$label, $about])
    <div class="card bg-base-100 border border-base-200 p-4 sm:px-6"><dt class="text-sm">{{ $label }}</dt><dd><span class="text-2xl font-semibold">{{ $format($figures[$key] ?? null) }}</span><span class="block text-sm text-base-content/70">{{ $about }}</span></dd></div>
    @endforeach
</dl>
@if ($fix = Navigation::link('backend.period-corrections.index', $me, ['period' => $period->id]))<p class="text-sm mt-3">{{ $corrections ? "Kỳ này đã có {$corrections} lần đính chính được duyệt; số ở trên là số sau đính chính." : 'Phát hiện sai sau khi chốt thì lập đính chính.' }} <a href="{{ $fix }}" class="link link-primary">Đính chính số liệu</a></p>@endif
<p class="text-sm text-base-content/70 mt-3">Số {{ \App\Support\Wording::scopeInline() }} đã lưu cố định lúc chốt.@if (in_array(null, array_map(fn ($key) => $figures[$key] ?? null, ['total', 'demand', 'offerings_confirmed']), true)) Dấu – là số chưa được lưu khi chốt kỳ này.@endif</p>
@else
<section class="card bg-base-100 border border-base-200" aria-label="Số liệu đã thu">
    <div class="card-body p-4 sm:p-6 gap-4">
        <div class="hidden lg:grid grid-cols-4 gap-6 text-xs text-base-content/70 border-b border-base-300 pb-2" aria-hidden="true"><span>Số liệu</span><span>Đã thu</span><span>Đơn vị đã nộp</span><span>Cảnh báo</span></div>
        <ul class="divide-y divide-base-200 text-sm -mt-4">
            @foreach ($rows as $row)
            @php
                $missing  = $row['expected'] - $row['submitted'];
                $chase    = $missing ? Navigation::link('backend.collection-progress.index', $me, ['period' => $period->id, 'stream' => $row['stream'], 'state' => 'missing']) : null;
                $url      = Navigation::link($row['route'], $me, ['period' => $period->id, ...$row['query']]);
            @endphp
            <li class="grid gap-x-6 gap-y-1 py-3 lg:grid-cols-4">
                <div><p class="font-medium">@if ($url)<a href="{{ $url }}" class="link link-hover link-primary">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif</p><p class="text-base-content/70">{{ $row['about'] }}</p></div>
                <p><span class="lg:hidden text-base-content/70">Đã thu: </span>{{ $row['collected'] }}</p>
                <div><p><span class="lg:hidden text-base-content/70">Đã nộp: </span>{{ $format($row['submitted']) }}/{{ $format($row['expected']) }} {{ $row['unit'] }}</p>
                    <progress class="progress progress-primary w-32 max-lg:hidden" value="{{ $row['submitted'] }}" max="{{ max(1, $row['expected']) }}" aria-hidden="true"></progress>
                    @if ($chase)<p><a href="{{ $chase }}" class="link">Xem {{ $format($missing) }} {{ $row['unit'] }} chưa nộp</a></p>@endif</div>
                <div>
                    @forelse ($row['todo'] as $text)<p class="flex gap-2"><span class="size-2 mt-1.5 shrink-0 rounded-full bg-warning" aria-hidden="true"></span>{{ $text }}</p>
                    @empty<p class="text-base-content/70">Không có cảnh báo</p>@endforelse
                </div>
            </li>
            @endforeach
        </ul>
        @if ($issues)<p class="text-sm text-base-content/70">Còn thiếu hoặc còn cảnh báo vẫn {{ $pending ? 'chốt' : 'gửi duyệt' }} được, nhưng số đã chốt thì không sửa lại được.</p>@endif
    </div>
</section>
@endif
@if ($pending)
@can('reporting_period.approve')
<dialog id="return-{{ $period->id }}" class="modal">
    <form method="POST" action="{{ route('backend.reporting-periods.return', $period) }}" class="modal-box max-w-md">@csrf
        <h3 class="font-bold text-lg">Trả lại {{ $period->name }}</h3>
        <p class="text-sm py-2">Các đơn vị sẽ sửa được số liệu trở lại. Người gửi thấy lý do này ở trang Kỳ báo cáo và Dashboard.</p>
        <label class="flex flex-col"><span class="text-xs font-medium mb-1">Cần sửa gì</span>
            <textarea name="reason" rows="3" required minlength="5" maxlength="255" placeholder="VD: Xác nhận nốt nhu cầu của khu công nghiệp…" class="textarea textarea-bordered textarea-sm w-full"></textarea></label>
        <div class="modal-action mt-4">
            <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button>
            <button class="btn btn-primary btn-sm">Trả lại</button>
        </div>
    </form>
</dialog>
@endcan
@endif
@endsection

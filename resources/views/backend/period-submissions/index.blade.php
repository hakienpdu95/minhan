@extends('layouts.backend')
@section('title', 'Nộp số liệu')

@section('content')
@include('backend.partials.data-process')
@php
    use App\Enums\SubmissionStatus as Status;
    use App\Enums\SubmissionStream as Stream;
    $n    = fn (int $value) => number_format($value, 0, ',', '.');
    $few  = config('reporting.min_cell_size');
    $when = fn ($time) => $time?->format('H:i d/m/Y');
@endphp
<div class="mb-5 max-w-3xl">
    <h1 class="text-2xl font-bold">Nộp số liệu</h1>
    <p class="text-sm text-base-content/70 mt-1">Nộp là báo đã nhập xong phần của mình. Sau khi nộp thì không sửa được, trừ khi mở lại hoặc bị trả lại.@if ($period?->due_on) Hạn nộp: <b>{{ $period->due_on->format('d/m/Y') }}</b>.@endif</p>
</div>

@if ($errors->any())
<div role="alert" class="alert alert-error py-2 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@if (! $period)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Chưa có kỳ báo cáo nào.</p>
@else
@if ($mine)
<section class="card bg-base-100 border border-base-200 mb-5" aria-label="Phần của tôi">
    <h2 class="font-semibold px-5 pt-4">Phần của tôi</h2>
    <ul class="divide-y divide-base-200 text-sm px-5">
        @foreach ($mine as $unit)
        @php($sent = $unit['submission'])
        <li class="py-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] items-start">
            <div><p class="font-medium">{{ $unit['name'] }}</p><p class="text-base-content/70">{{ $unit['stream']->label() }}</p></div>
            <div class="grid gap-1">
                <p>{{ $unit['counts']['total'] ? $n($unit['counts']['total']) . ' ' . $unit['stream']->noun() . ($unit['counts']['unconfirmed'] ? ', ' . $n($unit['counts']['unconfirmed']) . ' chờ xác nhận' : ', đã xác nhận hết') : 'Chưa có số liệu' }}</p>
                @if ($sent)
                <p class="flex flex-wrap items-center gap-2"><span class="badge badge-sm {{ $sent->status->badgeClass() }}">{{ $sent->status->label() }}</span>@if ($sent->is_late)<span class="badge badge-sm badge-warning">Nộp trễ hạn</span>@endif
                    <span class="text-base-content/70">{{ match ($sent->status) { Status::Returned => $when($sent->returned_at), Status::Accepted => $when($sent->accepted_at), default => $when($sent->submitted_at) } }}</span></p>
                @if ($sent->status === Status::Returned)<p>{{ $sent->is_self_reopened ? 'Tự mở lại' : 'Cần sửa' }}: {{ $sent->return_reason }}</p>@endif
                @endif
            </div>
            @if ($editable)
            @if (! $sent?->locksUnit())
            <form method="POST" action="{{ route('backend.period-submissions.store') }}" onsubmit="return confirm(@js(($unit['counts']['unconfirmed'] ? "Còn {$n($unit['counts']['unconfirmed'])} dòng chờ xác nhận, chưa được tính vào số tổng hợp.\n" : '') . ($unit['counts']['total'] ? '' : "Phần này chưa có số liệu, nộp nghĩa là không phát sinh trong kỳ.\n") . 'Nộp phần này?'))">@csrf
                <input type="hidden" name="period_id" value="{{ $period->id }}"><input type="hidden" name="stream" value="{{ $unit['stream']->value }}"><input type="hidden" name="key" value="{{ $unit['key'] }}">
                <button class="btn btn-primary btn-sm" @disabled($unit['stream'] === Stream::Labor && ! $unit['counts']['total'])>{{ $sent ? 'Nộp lại' : ($unit['counts']['total'] ? 'Nộp' : 'Nộp: không phát sinh') }}</button>
            </form>
            @elseif ($sent->status === Status::Submitted)
            <form method="POST" action="{{ route('backend.period-submissions.reopen', $sent) }}" class="flex gap-2">@csrf
                <input name="reason" required minlength="5" maxlength="500" aria-label="Lý do mở lại" placeholder="Lý do mở lại" class="input input-bordered input-sm w-44"><button class="btn btn-outline btn-sm">Mở lại để sửa</button>
            </form>
            @endif
            @endif
        </li>
        @endforeach
    </ul>
</section>
@elseif (! $reviews)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Bạn chưa được giao phần số liệu nào để nộp.</p>
@endif

@if ($reviews)
<section class="card bg-base-100 border border-base-200" aria-label="Các đơn vị đã nộp">
    <h2 class="font-semibold px-5 pt-4">Các đơn vị đã nộp</h2>
    <ul class="divide-y divide-base-200 text-sm px-5">
        @forelse ($incoming as $sent)
        <li class="py-4 grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)_auto] items-start">
            <div><p class="font-medium">{{ $sent->stream === Stream::Labor ? ($wards[$sent->ward_code] ?? $sent->ward_code) : $sent->organization?->name }}</p><p class="text-base-content/70">{{ $sent->stream->label() }}</p></div>
            <div class="grid gap-1">
                <p class="flex flex-wrap items-center gap-2"><span class="badge badge-sm {{ $sent->status->badgeClass() }}">{{ $sent->status->label() }}</span>@if ($sent->is_late)<span class="badge badge-sm badge-warning">Nộp trễ hạn</span>@endif</p>
                <p class="text-base-content/70">Nộp {{ $when($sent->submitted_at) }}{{ $sent->submitter ? ', ' . $sent->submitter->name : '' }}. {{ $sent->unconfirmed_count === 0 ? 'Lúc nộp đã xác nhận hết' : 'Lúc nộp còn ' . ($sent->stream === Stream::Labor && $sent->unconfirmed_count < $few ? "dưới {$few}" : $n($sent->unconfirmed_count)) . ' dòng chờ xác nhận' }}.</p>
                @if ($sent->status === Status::Returned)<p>{{ $sent->is_self_reopened ? 'Đơn vị tự mở lại' : 'Đã trả lại' }}: {{ $sent->return_reason }}</p>@endif
            </div>
            @if ($editable && $sent->locksUnit())
            <div class="flex flex-wrap gap-2 lg:justify-end">
                @if ($sent->status === Status::Submitted && $sent->submitted_by !== auth()->id())
                <form method="POST" action="{{ route('backend.period-submissions.accept', $sent) }}">@csrf<button class="btn btn-primary btn-sm">Nhận</button></form>
                @endif
                <form method="POST" action="{{ route('backend.period-submissions.return', $sent) }}" class="flex gap-2">@csrf
                    <input name="reason" required minlength="5" maxlength="500" aria-label="Cần sửa gì" placeholder="Cần sửa gì" class="input input-bordered input-sm w-44"><button class="btn btn-outline btn-sm">Trả lại</button>
                </form>
            </div>
            @endif
        </li>
        @empty
        <li class="py-6 text-base-content/70">Chưa có đơn vị nào nộp trong kỳ này.</li>
        @endforelse
    </ul>
    <div class="px-5 pb-4">{{ $incoming->links() }}</div>
</section>
@endif
@endif
@endsection

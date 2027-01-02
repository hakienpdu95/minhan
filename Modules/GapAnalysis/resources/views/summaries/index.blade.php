@extends('layouts.backend')
@section('title', 'Tổng hợp khoảng cách')

@section('content')
@include('backend.partials.assessment-process')
@php use Illuminate\Support\Str; @endphp
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Tổng hợp khoảng cách</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Mỗi vị trí thiếu năng lực nào, bao nhiêu người. Chốt xong thì đặt đào tạo được.</p>
</div>

@foreach ($errors->all() as $error)<div role="alert" class="alert alert-error py-3 px-4 mb-4 text-sm">{{ $error }}</div>@endforeach

<div class="card bg-base-100 border border-base-200 overflow-x-auto">
    @if ($all)
    <table class="table">
        <thead><tr><th>Đơn vị</th><th>Vị trí</th><th>Bản mới nhất</th><th></th></tr></thead>
        <tbody>
            @forelse ($summaries as $summary)
            <tr>
                <td>{{ $summary->organization->name }}</td>
                <td class="font-semibold">{{ $summary->jobPosition->name }}</td>
                <td class="whitespace-nowrap">v{{ $summary->version_no }}, chốt {{ $summary->finalized_at->format('d/m/Y') }}</td>
                <td class="text-right"><a href="{{ route('backend.gap-summaries.show', $summary) }}" class="btn btn-outline btn-sm" aria-label="Xem {{ $summary->jobPosition->name }}">Xem</a></td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center text-base-content/70 py-8">Chưa có đơn vị nào chốt bản tổng hợp.</td></tr>
            @endforelse
        </tbody>
    </table>
    @else
    <table class="table">
        <thead><tr><th>Vị trí</th><th>Cần đào tạo</th><th>Tình trạng</th><th></th></tr></thead>
        <tbody>
            @forelse ($positions as $row)
            @php $name = $row->position->name; @endphp
            <tr>
                <td class="min-w-48"><span class="font-semibold">{{ $name }}</span><span class="block text-xs text-base-content/70">{{ $row->holders ? "{$row->holders} người đang giữ" : 'Chưa có ai giữ' }}</span></td>
                <td class="min-w-56">
                    @foreach ($row->needs->take(2) as $need)<p>{{ Str::after($need['competency'], ' – ') }}: <strong>{{ $need['needs'] }} người</strong></p>@endforeach
                    @if ($row->needs->count() > 2)<p class="text-xs text-base-content/70">và {{ $row->needs->count() - 2 }} năng lực khác</p>@endif
                    @if ($row->needs->isEmpty())<span class="text-base-content/70">{{ $row->current ? 'Không có ai' : 'Chưa biết' }}</span>@endif
                </td>
                <td class="min-w-40">
                    @if ($row->draft)<span class="badge badge-sm badge-warning whitespace-nowrap">Chờ chốt v{{ $row->draft->version_no }}</span>
                    @elseif ($row->stale)<span class="badge badge-sm badge-warning whitespace-nowrap">Cần lập lại</span><span class="block text-xs mt-1">{{ $row->stale }}</span>
                    @elseif ($row->current)<span class="badge badge-sm badge-success whitespace-nowrap">Đã chốt</span>
                    @else<span class="badge badge-sm badge-ghost whitespace-nowrap">Chưa lập</span>@endif
                    @if ($row->current)<span class="block text-xs text-base-content/70 mt-1">{{ $row->draft ? 'Đang dùng ' : '' }}v{{ $row->current->version_no }}, {{ $row->current->finalized_at->format('d/m/Y') }}</span>@endif
                </td>
                <td>
                    <div class="flex justify-end gap-2">
                        @if ($row->current)<a href="{{ route('backend.gap-summaries.show', $row->current) }}" class="btn btn-sm {{ $row->draft || $row->stale ? 'btn-ghost' : 'btn-outline' }}" aria-label="Xem {{ $name }}">Xem</a>@endif
                        @if ($row->draft)<a href="{{ route('backend.gap-summaries.show', $row->draft) }}" class="btn btn-primary btn-sm whitespace-nowrap" aria-label="Xem và chốt {{ $name }}">Xem và chốt</a>
                        @elseif ($row->active && $row->holders && (! $row->current || $row->stale))
                        <form method="POST" action="{{ route('backend.gap-summaries.store') }}">@csrf<input type="hidden" name="job_position_id" value="{{ $row->position->id }}">
                            <button class="btn btn-primary btn-sm whitespace-nowrap" aria-label="Lập bản tổng hợp {{ $name }}">{{ $row->current ? 'Lập bản mới' : 'Lập bản tổng hợp' }}</button></form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="4" class="text-center text-base-content/70 py-8">Đơn vị chưa có hồ sơ vị trí nào đang hiệu lực.</td></tr>
            @endforelse
        </tbody>
    </table>
    @endif
</div>
<div class="mt-4">{{ ($all ? $summaries : $positions)->links() }}</div>
@endsection

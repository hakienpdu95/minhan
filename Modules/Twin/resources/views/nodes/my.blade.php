@extends('layouts.backend')
@section('title', 'Bản sao số của tôi')

@section('content')
@include('backend.partials.assessment-process')
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Bản sao số của tôi</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Bạn đang ở cấp nào ở từng năng lực, vị trí của bạn cần cấp nào. Kết quả lấy từ các phiếu đánh giá đã chốt.</p>
</div>

@if ($units->isNotEmpty())
@include('twin::nodes._legend')
@endif

@forelse ($units as $unit)
<section class="card bg-base-100 border border-base-200 mb-4" aria-label="{{ $unit->organization }}">
    <div class="p-4">
        <h2 class="font-semibold">{{ $unit->position ?? 'Chưa có hồ sơ vị trí' }}</h2>
        <p class="text-sm text-base-content/70">{{ $unit->organization }}@if ($unit->required) · Đạt {{ $unit->met }}/{{ $unit->required }} năng lực vị trí yêu cầu @endif</p>
    </div>
    <div class="overflow-x-auto border-t border-base-200">
        <table class="table table-sm">
            <thead><tr><th>Năng lực</th><th>Hiện có</th><th>Vị trí cần</th><th>Kết luận</th><th>Lần trước</th><th>Độ tin cậy</th><th>Ngày có kết quả</th></tr></thead>
            <tbody>
                @foreach ($unit->items as $item)
                <tr>
                    <td class="font-medium">@if ($item->nodeId)<a href="{{ route('backend.twin.nodes.show', $item->nodeId) }}" class="link link-hover">{{ $item->name }}</a>@else{{ $item->name }}@endif</td>
                    <td>{{ $item->nodeId ? $item->label : 'Chưa có' }}</td>
                    <td>{{ $item->target ? \Modules\CompetencyFramework\Enums\ProficiencyScale::text($item->target) : 'Không bắt buộc' }}</td>
                    <td>@include('twin::nodes._verdict')</td>
                    <td>{{ $item->previous ?? ($item->nodeId ? 'Lần đầu' : '') }}</td>
                    <td>{{ $item->nodeId ? \Modules\Twin\Support\TwinOverview::confidenceLabel($item->confidence) : '' }}</td>
                    <td class="whitespace-nowrap">{{ $item->updatedAt?->format('d/m/Y') }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@empty
<div class="card bg-base-100 border border-base-200 p-8 text-center text-sm">
    <p class="font-medium">Bạn chưa có kết quả nào.</p>
    <p class="text-base-content/70 mt-1">Kết quả xuất hiện khi quản lý hoặc chuyên gia chốt phiếu đánh giá của bạn. Trong lúc chờ, bạn có thể nộp minh chứng.</p>
    @can('create', \Modules\Evidence\Models\Evidence::class)
    <a href="{{ route('backend.evidences.create') }}" class="btn btn-primary btn-sm mt-4 self-center">Nộp minh chứng</a>
    @endcan
</div>
@endforelse

@if ($old->isNotEmpty())
<section class="card bg-base-100 border border-base-200 p-4 text-sm" aria-label="Kết quả của hồ sơ đã gộp">
    <h2 class="font-semibold">Kết quả của hồ sơ đã gộp</h2>
    <p class="text-base-content/70 mb-2">Giữ lại để tra cứu, không còn là kết quả chính thức.</p>
    <ul class="space-y-1">
        @foreach ($old as $node)
        <li><a href="{{ route('backend.twin.nodes.show', $node) }}" class="link">{{ $node->competency->name }}</a> · {{ $node->currentSnapshot?->levelLabel() ?? 'Chưa có kết quả' }} · {{ $node->organization->name }}</li>
        @endforeach
    </ul>
</section>
@endif
@endsection

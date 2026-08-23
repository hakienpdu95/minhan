@extends('layouts.backend')
@section('title', 'Bản sao số năng lực')

@section('content')

<div class="mb-6">
    <h1 class="text-2xl font-bold text-base-content">Bản sao số năng lực</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Trạng thái năng lực hiện hành của toàn bộ nhân sự</p>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Nhân sự</th>
                    <th>Năng lực</th>
                    <th>Mức hiện hành</th>
                    <th>Điểm số</th>
                    <th>Độ tin cậy</th>
                    <th>Cập nhật</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($nodes as $node)
                <tr class="hover cursor-pointer" onclick="window.location='{{ route('backend.twin.nodes.show', $node) }}'">
                    <td class="font-medium">{{ $node->person->full_name }}</td>
                    <td>{{ $node->competency->name }}</td>
                    <td>
                        @if($node->currentSnapshot?->proficiencyLevel)
                        <span class="badge badge-sm badge-success">{{ $node->currentSnapshot->proficiencyLevel->level_code }}</span>
                        @else
                        <span class="badge badge-sm badge-neutral">M0</span>
                        @endif
                        @if($node->currentSnapshot?->has_invalidated_inputs)
                        <span class="tooltip" data-tip="Chứa minh chứng đã bị thu hồi/hết hạn"><span class="badge badge-error badge-sm">⚠️</span></span>
                        @endif
                    </td>
                    <td class="text-xs">{{ $node->currentSnapshot?->numeric_score ?? '—' }}</td>
                    <td class="text-xs">{{ $node->currentSnapshot?->confidence_level ? 'C' . $node->currentSnapshot->confidence_level : '—' }}</td>
                    <td class="text-xs">{{ $node->currentSnapshot?->created_at?->format('d/m/Y H:i') ?? '—' }}</td>
                    <td class="text-right">
                        <a href="{{ route('backend.twin.nodes.show', $node) }}" class="btn btn-ghost btn-xs">Xem trục thời gian</a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-base-content/40 py-6">Chưa có Bản sao số nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

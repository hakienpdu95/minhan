@extends('layouts.backend')
@section('title', 'Lịch sử phiên bản')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Lịch sử phiên bản</h1>
        <p class="text-sm text-base-content/50 mt-0.5">So sánh điểm năng lực qua các phiên bản Bản sao số (T0..Tn) của {{ $person?->full_name ?? 'bạn' }}</p>
    </div>
    <a href="{{ route('backend.twin.my') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

<div class="card bg-base-100 shadow-sm border border-base-200">
    <div class="overflow-x-auto">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Năng lực</th>
                    @foreach($versions as $v)
                    <th class="text-center">T{{ $v }}</th>
                    @endforeach
                    <th class="text-center">Xu hướng</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                @php
                    $present = $row['scores']->filter();
                    $last = $present->last();
                    $prev = $present->count() >= 2 ? $present->slice(0, -1)->last() : null;
                    $trend = null;
                    if ($last && $prev) {
                        $trend = $last->numeric_score <=> $prev->numeric_score;
                    }
                @endphp
                <tr>
                    <td class="font-medium">{{ $row['competency']->name ?? '—' }}<div class="text-xs font-normal text-base-content/70">{{ $row['organization']->name }}</div></td>
                    @foreach($row['scores'] as $snapshot)
                    @php
                        $contextLabel = null;
                        if ($snapshot !== null) {
                            $org = $snapshot->snapshotContext?->membership?->organization;
                            $contextLabel = $org !== null ? 'Tại ' . $org->name : ($snapshot->snapshotContext !== null ? 'Cá nhân độc lập' : null);
                        }
                    @endphp
                    <td class="text-center">
                        @if($snapshot === null)
                        <span class="text-base-content/20 text-xs">—</span>
                        @else
                            @if($snapshot->has_invalidated_inputs)
                            <span class="badge badge-sm badge-warning">Cần chấm lại</span>
                            @elseif($snapshot->proficiencyLevel === null)
                            <span class="badge badge-sm {{ $snapshot->levelValue() === 0 ? 'badge-error' : 'badge-ghost' }}">{{ $snapshot->levelLabel() }}</span>
                            @else
                            <span class="badge badge-sm badge-success">{{ $snapshot->proficiencyLevel->level_code }}</span>
                            @endif
                            @if($contextLabel)
                            <div class="text-[10px] text-base-content/40 mt-0.5">{{ $contextLabel }}</div>
                            @endif
                        @endif
                    </td>
                    @endforeach
                    <td class="text-center">
                        @if($trend === 1)
                        <span class="text-success" title="Tăng so với phiên bản trước">↑</span>
                        @elseif($trend === -1)
                        <span class="text-error" title="Giảm so với phiên bản trước">↓</span>
                        @elseif($trend === 0)
                        <span class="text-base-content/40" title="Không đổi">→</span>
                        @else
                        <span class="text-base-content/20">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="{{ count($versions) + 2 }}" class="text-center text-base-content/40 py-6">Chưa có Bản sao số nào được hình thành.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@endsection

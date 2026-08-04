@extends('layouts.backend')
@section('title', 'Delegation')

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('backend.delegations.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Delegation</a>

    <div class="flex items-center gap-2 mb-5">
        <h1 class="text-2xl font-bold text-base-content">{{ $delegation->delegator->name }} → {{ $delegation->delegatee->name }}</h1>
        <span class="badge {{ $delegation->isCurrentlyActive() ? 'badge-success' : $delegation->status->badgeClass() }}">
            {{ $delegation->isCurrentlyActive() ? 'Đang hiệu lực' : $delegation->status->label() }}
        </span>
    </div>

    <div class="bg-base-100 border border-base-200 rounded-xl p-4 mb-4">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between"><dt class="text-base-content/50">Permissions</dt><dd class="text-right">{{ implode(', ', $delegation->permission_names) }}</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Lý do</dt><dd class="text-right">{{ $delegation->reason }}</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Hiệu lực</dt><dd>{{ $delegation->start_at->format('d/m/Y H:i') }} → {{ $delegation->end_at->format('d/m/Y H:i') }}</dd></div>
            @if($delegation->revoked_at)
            <div class="flex justify-between"><dt class="text-base-content/50">Đã thu hồi lúc</dt><dd>{{ $delegation->revoked_at->format('d/m/Y H:i') }}</dd></div>
            @endif
        </dl>
    </div>

    @can('update', $delegation)
    @if($delegation->status->value !== 'revoked')
    <form method="POST" action="{{ route('backend.delegations.destroy', $delegation) }}" onsubmit="return confirm('Thu hồi delegation này?')">
        @csrf @method('DELETE')
        <button type="submit" class="btn btn-error btn-outline btn-sm">Thu hồi</button>
    </form>
    @endif
    @endcan
</div>
@endsection

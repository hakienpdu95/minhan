@extends('layouts.backend')
@section('title', 'Invitation — ' . $invitation->email)

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('backend.invitations.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Invitations</a>

    <div class="flex items-center gap-2 mb-5">
        <h1 class="text-2xl font-bold text-base-content">{{ $invitation->email }}</h1>
        <span class="badge {{ $invitation->status->badgeClass() }}">{{ $invitation->status->label() }}</span>
    </div>

    @if(session('accept_url'))
    <div class="alert alert-success mb-4 text-sm break-all">
        <div>
            <strong>Link kích hoạt (copy gửi cho người dùng — chỉ hiện 1 lần):</strong><br>
            <code class="text-xs">{{ session('accept_url') }}</code>
        </div>
    </div>
    @endif

    <div class="bg-base-100 border border-base-200 rounded-xl p-4 mb-4">
        <dl class="text-sm space-y-1.5">
            <div class="flex justify-between"><dt class="text-base-content/50">Person</dt><dd>{{ $invitation->person?->legal_name ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Role đề xuất</dt><dd>{{ $invitation->proposedRole?->name ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Người mời</dt><dd>{{ $invitation->invitedBy?->name ?? '—' }}</dd></div>
            <div class="flex justify-between"><dt class="text-base-content/50">Hết hạn</dt><dd>{{ $invitation->expires_at->format('d/m/Y H:i') }}</dd></div>
            @if($invitation->used_at)
            <div class="flex justify-between"><dt class="text-base-content/50">Đã dùng</dt><dd>{{ $invitation->used_at->format('d/m/Y H:i') }}</dd></div>
            @endif
        </dl>
    </div>

    @can('update', $invitation)
    <div class="flex items-center gap-2">
        @if($invitation->status->value === 'pending')
        <form method="POST" action="{{ route('backend.invitations.resend', $invitation) }}">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline">Gửi lại (revoke token cũ)</button>
        </form>
        <form method="POST" action="{{ route('backend.invitations.revoke', $invitation) }}" onsubmit="return confirm('Thu hồi invitation này?')">
            @csrf
            <button type="submit" class="btn btn-sm btn-error btn-outline">Thu hồi</button>
        </form>
        @endif
    </div>
    @endcan
</div>
@endsection

@extends('layouts.backend')
@section('title', 'Invitations')

@section('content')
<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Invitations</h1>
            <p class="text-sm text-base-content/50 mt-0.5">Mời người dùng vào hệ thống — token one-time, hết hạn sau 72 giờ.</p>
        </div>
        @can('create', \Modules\Person\Models\Invitation::class)
        <a href="{{ route('backend.invitations.create') }}" class="btn btn-primary btn-sm">+ Mời người dùng</a>
        @endcan
    </div>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Email</th><th>Person</th><th>Role đề xuất</th><th>Hết hạn</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
                @forelse($invitations as $inv)
                    <tr>
                        <td class="text-sm">{{ $inv->email }}</td>
                        <td class="text-sm">{{ $inv->person?->legal_name ?? '—' }}</td>
                        <td class="text-sm">{{ $inv->proposedRole?->name ?? '—' }}</td>
                        <td class="text-xs text-base-content/50">{{ $inv->expires_at->format('d/m/Y H:i') }}</td>
                        <td><span class="badge {{ $inv->status->badgeClass() }} badge-sm">{{ $inv->status->label() }}</span></td>
                        <td><a href="{{ route('backend.invitations.show', $inv) }}" class="btn btn-ghost btn-xs">Xem</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có invitation nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $invitations->links() }}</div>
</div>
@endsection

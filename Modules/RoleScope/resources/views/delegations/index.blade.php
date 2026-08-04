@extends('layouts.backend')
@section('title', 'Delegation')

@section('content')
<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Delegation</h1>
            <p class="text-sm text-base-content/50 mt-0.5">Ủy quyền tạm thời, time-boxed — chỉ với permission bạn đang có.</p>
        </div>
        <a href="{{ route('backend.delegations.create') }}" class="btn btn-primary btn-sm">+ Tạo delegation</a>
    </div>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Delegator</th><th>Delegatee</th><th>Permissions</th><th>Hiệu lực</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
                @forelse($delegations as $d)
                    <tr>
                        <td class="text-sm">{{ $d->delegator->name }}</td>
                        <td class="text-sm">{{ $d->delegatee->name }}</td>
                        <td class="text-xs">{{ implode(', ', array_slice($d->permission_names, 0, 2)) }}{{ count($d->permission_names) > 2 ? ' +' . (count($d->permission_names) - 2) : '' }}</td>
                        <td class="text-xs text-base-content/50">{{ $d->start_at->format('d/m/Y H:i') }} → {{ $d->end_at->format('d/m/Y H:i') }}</td>
                        <td><span class="badge {{ $d->isCurrentlyActive() ? 'badge-success' : $d->status->badgeClass() }} badge-sm">{{ $d->isCurrentlyActive() ? 'Đang hiệu lực' : $d->status->label() }}</span></td>
                        <td><a href="{{ route('backend.delegations.show', $d) }}" class="btn btn-ghost btn-xs">Xem</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có delegation nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $delegations->links() }}</div>
</div>
@endsection

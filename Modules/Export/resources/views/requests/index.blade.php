@extends('layouts.backend')
@section('title', 'Export Request')

@section('content')
<div class="max-w-4xl">
    <h1 class="text-2xl font-bold text-base-content mb-5">Export Request — Xuất dữ liệu nhạy cảm</h1>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Phạm vi</th><th>Người yêu cầu</th><th>Trạng thái</th><th>Người duyệt</th><th>Hết hạn</th><th></th></tr></thead>
            <tbody>
                @forelse($requests as $req)
                    <tr>
                        <td class="text-sm">{{ $req->scope_type->label() }} — {{ $req->scope_label }}</td>
                        <td class="text-sm">{{ $req->requestedBy?->name ?? '—' }}</td>
                        <td><span class="badge badge-sm {{ $req->status->badgeClass() }}">{{ $req->status->label() }}</span></td>
                        <td class="text-sm">{{ $req->approvedBy?->name ?? '—' }}</td>
                        <td class="text-sm">{{ $req->expires_at?->format('d/m/Y H:i') ?? '—' }}</td>
                        <td><a href="{{ route('backend.export-requests.show', $req) }}" class="link link-primary text-sm">Xem</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có export request nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
</div>
@endsection

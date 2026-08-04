@extends('layouts.backend')
@section('title', 'Person')

@section('content')
<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Person</h1>
            <p class="text-sm text-base-content/50 mt-0.5">Hồ sơ cá nhân — tách khỏi Employee, có thể tồn tại trước khi có tài khoản.</p>
        </div>
        @can('create', \Modules\Person\Models\Person::class)
        <a href="{{ route('backend.persons.create') }}" class="btn btn-primary btn-sm">+ Thêm person</a>
        @endcan
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-2 mb-4 bg-base-100 border border-base-200 rounded-xl p-3">
        <div class="form-control flex-1 min-w-[200px]">
            <label class="label label-text text-xs py-0.5">Tìm theo tên/email</label>
            <input type="text" name="search" value="{{ request('search') }}" class="input input-sm input-bordered w-full">
        </div>
        <button type="submit" class="btn btn-sm btn-primary">Lọc</button>
    </form>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Tên</th><th>Email</th><th>Phone</th><th>Account</th><th>Trạng thái</th><th></th></tr></thead>
            <tbody>
                @forelse($persons as $p)
                    <tr>
                        <td><a href="{{ route('backend.persons.show', $p) }}" class="link link-hover">{{ $p->legal_name }}</a></td>
                        <td class="text-sm">{{ $p->email ?? '—' }}</td>
                        <td class="text-sm">{{ $p->phone ?? '—' }}</td>
                        <td class="text-sm">{{ $p->user?->name ?? '— Chưa có account —' }}</td>
                        <td><span class="badge {{ $p->status->badgeClass() }} badge-sm">{{ $p->status->label() }}</span></td>
                        <td><a href="{{ route('backend.persons.show', $p) }}" class="btn btn-ghost btn-xs">Xem</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-base-content/40 py-6">Chưa có person nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $persons->links() }}</div>
</div>
@endsection

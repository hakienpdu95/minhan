@extends('layouts.backend')
@section('title', 'Vị trí (Position)')

@section('content')
<div>
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Position Directory</h1>
            <p class="text-sm text-base-content/50 mt-0.5">Vị trí công việc cụ thể trong từng phòng ban — tách khỏi danh mục chức danh (Job Title).</p>
        </div>
        @can('create', \Modules\Position\Models\Position::class)
        <a href="{{ route('backend.positions.create') }}" class="btn btn-primary btn-sm">+ Thêm vị trí</a>
        @endcan
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-2 mb-4 bg-base-100 border border-base-200 rounded-xl p-3">
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Phòng ban</label>
            <select name="department_id" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($departments as $d)
                    <option value="{{ $d->id }}" @selected(request('department_id') == $d->id)>{{ $d->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Trạng thái</label>
            <select name="status" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($statuses as $s)
                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
    </form>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Mã</th><th>Vị trí</th><th>Phòng ban</th><th>Chức danh</th><th>Headcount</th><th>Quản lý</th><th>Trạng thái</th><th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($positions as $p)
                    <tr>
                        <td class="font-mono text-xs">{{ $p->code }}</td>
                        <td><a href="{{ route('backend.positions.show', $p) }}" class="link link-hover">{{ $p->title }}</a></td>
                        <td class="text-sm">{{ $p->department?->name }}</td>
                        <td class="text-sm text-base-content/60">{{ $p->jobTitle?->name ?? '—' }}</td>
                        <td>{{ $p->headcount }}</td>
                        <td class="text-sm text-base-content/60">{{ $p->managerPosition?->title ?? '—' }}</td>
                        <td><span class="badge {{ $p->status->badgeClass() }} badge-sm">{{ $p->status->label() }}</span></td>
                        <td><a href="{{ route('backend.positions.show', $p) }}" class="btn btn-ghost btn-xs">Xem</a></td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-base-content/40 py-6">Chưa có vị trí nào.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $positions->links() }}</div>
</div>
@endsection

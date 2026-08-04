@extends('layouts.backend')
@section('title', 'Permission Catalog')

@section('content')
<div>
    <div class="mb-5">
        <h1 class="text-2xl font-bold text-base-content">Permission Catalog</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Bổ sung metadata resource/action/scope cho permission hiện có (Spatie) — RBAC-01/02. Không thay thế cơ chế phân quyền hiện tại.</p>
    </div>

    <form method="GET" class="flex flex-wrap items-end gap-2 mb-4 bg-base-100 border border-base-200 rounded-xl p-3">
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Resource</label>
            <select name="resource" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($resources as $r)
                    <option value="{{ $r }}" @selected(request('resource') === $r)>{{ $r }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Sensitivity</label>
            <select name="sensitivity" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                <option value="normal" @selected(request('sensitivity')==='normal')>normal</option>
                <option value="high" @selected(request('sensitivity')==='high')>high</option>
            </select>
        </div>
    </form>

    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Permission</th><th>Resource</th><th>Action</th><th>Default scope</th><th>Scope-aware</th><th>Sensitivity</th></tr></thead>
            <tbody>
                @foreach($definitions as $d)
                    <tr>
                        <td class="font-mono text-xs">{{ $d->permission_name }}</td>
                        <td class="text-sm">{{ $d->resource }}</td>
                        <td class="text-sm">{{ $d->action }}</td>
                        <td><span class="badge badge-ghost badge-sm">{{ $d->default_scope }}</span></td>
                        <td>{{ $d->constrained_by_scope ? '✓' : '—' }}</td>
                        <td><span class="badge {{ $d->sensitivity === 'high' ? 'badge-error' : 'badge-ghost' }} badge-sm">{{ $d->sensitivity }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $definitions->links() }}</div>
</div>
@endsection

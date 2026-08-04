@extends('layouts.backend')
@section('title', 'Open Decision Register')

@section('content')
<div>
    {{-- ── Page header ──────────────────────────────────────────────────── --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold text-base-content">Open Decision Register</h1>
            <p class="text-sm text-base-content/50 mt-0.5">
                34 quyết định OPEN-* từ <code>spec/thuchoc/GAP_ANALYSIS_v1.0.md</code> §2.2 — chốt Sprint-0 trước khi mở Phase 1.
            </p>
        </div>
    </div>

    {{-- ── Stat cards ────────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-4">
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4 shadow-sm">
            <div class="stat-title text-xs">Sprint-0 chưa chốt</div>
            <div class="stat-value text-2xl {{ $sprint0Open > 0 ? 'text-warning' : 'text-success' }}">{{ $sprint0Open }}</div>
            <div class="stat-desc text-xs">/ 8 mục Sprint-0</div>
        </div>
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4 shadow-sm">
            <div class="stat-title text-xs">Tổng chưa chốt</div>
            <div class="stat-value text-2xl">{{ $totalOpen }}</div>
            <div class="stat-desc text-xs">/ 34 mục Register</div>
        </div>
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4 shadow-sm">
            <div class="stat-title text-xs">Exit criteria Sprint-0</div>
            <div class="stat-value text-2xl {{ $sprint0Open === 0 ? 'text-success' : 'text-base-content/30' }}">
                {{ $sprint0Open === 0 ? '✓ Đạt' : 'Chưa đạt' }}
            </div>
            <div class="stat-desc text-xs">Toàn bộ OPEN Sprint-0 phải "Đã chốt"</div>
        </div>
    </div>

    {{-- ── Filter bar ────────────────────────────────────────────────────── --}}
    <form method="GET" action="{{ route('backend.open-decisions.index') }}"
          class="flex flex-wrap items-end gap-2 mb-4 bg-base-100 border border-base-200 rounded-xl p-3">
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Nguồn</label>
            <select name="register_source" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($registerSources as $src)
                    <option value="{{ $src->value }}" @selected(($filters['register_source'] ?? null) === $src->value)>{{ $src->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Priority band</label>
            <select name="priority_band" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($priorityBands as $band)
                    <option value="{{ $band->value }}" @selected(($filters['priority_band'] ?? null) === $band->value)>{{ $band->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-control">
            <label class="label label-text text-xs py-0.5">Trạng thái</label>
            <select name="status" class="select select-sm select-bordered" onchange="this.form.submit()">
                <option value="">Tất cả</option>
                @foreach($statuses as $st)
                    <option value="{{ $st->value }}" @selected(($filters['status'] ?? null) === $st->value)>{{ $st->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="form-control flex-1 min-w-[200px]">
            <label class="label label-text text-xs py-0.5">Tìm theo mã / câu hỏi</label>
            <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                   class="input input-sm input-bordered w-full" placeholder="VD: OPEN-01 hoặc PostgreSQL">
        </div>
        <button type="submit" class="btn btn-sm btn-primary">Lọc</button>
        @if(array_filter($filters))
            <a href="{{ route('backend.open-decisions.index') }}" class="btn btn-sm btn-ghost">Xóa lọc</a>
        @endif
    </form>

    {{-- ── Table ─────────────────────────────────────────────────────────── --}}
    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead>
                <tr>
                    <th>Mã</th>
                    <th>Câu hỏi</th>
                    <th>Priority band</th>
                    <th>Owner</th>
                    <th>Hạn chốt</th>
                    <th>Trạng thái</th>
                    <th>Phương án đã chọn</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($decisions as $decision)
                    <tr class="{{ $decision->status->value === 'open' && $decision->priority_band->value === 'sprint_0' ? 'bg-warning/10' : '' }}">
                        <td><span class="font-mono text-xs">{{ $decision->code }}</span></td>
                        <td class="max-w-md">
                            <a href="{{ route('backend.open-decisions.show', $decision) }}" class="link link-hover">
                                {{ \Illuminate\Support\Str::limit($decision->question, 90) }}
                            </a>
                        </td>
                        <td><span class="badge {{ $decision->priority_band->badgeClass() }} badge-sm">{{ $decision->priority_band->label() }}</span></td>
                        <td class="text-xs text-base-content/60">{{ $decision->owner_label }}</td>
                        <td class="text-xs text-base-content/60">{{ $decision->deadline_label }}</td>
                        <td><span class="badge {{ $decision->status->badgeClass() }} badge-sm">{{ $decision->status->label() }}</span></td>
                        <td class="text-xs max-w-xs">
                            {{ $decision->logEntries->first()?->chosen_option ? \Illuminate\Support\Str::limit($decision->logEntries->first()->chosen_option, 60) : '—' }}
                        </td>
                        <td>
                            <a href="{{ route('backend.open-decisions.show', $decision) }}" class="btn btn-ghost btn-xs">Xem</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="text-center text-base-content/40 py-6">Không có mục nào khớp bộ lọc.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

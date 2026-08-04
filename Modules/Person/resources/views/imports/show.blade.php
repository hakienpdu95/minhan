@extends('layouts.backend')
@section('title', 'Import batch — ' . $batch->file_name)

@section('content')
<div class="max-w-3xl">
    <a href="{{ route('backend.persons.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Person</a>

    <div class="flex items-center gap-2 mb-5">
        <h1 class="text-2xl font-bold text-base-content">{{ $batch->file_name }}</h1>
        <span class="badge {{ $batch->status->badgeClass() }}">{{ $batch->status->label() }}</span>
    </div>

    @error('error_rate')<div class="alert alert-error text-sm mb-4">{{ $message }}</div>@enderror

    <div class="grid grid-cols-4 gap-3 mb-5">
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4">
            <div class="stat-title text-xs">Tổng dòng</div>
            <div class="stat-value text-xl">{{ $batch->total_rows }}</div>
        </div>
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4">
            <div class="stat-title text-xs">Hợp lệ</div>
            <div class="stat-value text-xl text-success">{{ $batch->valid_rows }}</div>
        </div>
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4">
            <div class="stat-title text-xs">Lỗi</div>
            <div class="stat-value text-xl text-error">{{ $batch->invalid_rows }}</div>
        </div>
        <div class="stat bg-base-100 border border-base-200 rounded-xl py-3 px-4">
            <div class="stat-title text-xs">Đã commit</div>
            <div class="stat-value text-xl">{{ $batch->committed_rows }}</div>
        </div>
    </div>

    @if($batch->status->value === 'validated')
    <div class="mb-5">
        <form method="POST" action="{{ route('backend.person-imports.commit', $batch) }}" onsubmit="return confirm('Commit {{ $batch->valid_rows }} person hợp lệ? {{ $batch->invalid_rows }} dòng lỗi sẽ bị bỏ qua.')">
            @csrf
            <button type="submit" class="btn btn-primary btn-sm">Commit ({{ $batch->valid_rows }} dòng hợp lệ)</button>
        </form>
    </div>
    @endif

    {{-- ── Preview / reconciliation ─────────────────────────────────────── --}}
    <div class="overflow-x-auto bg-base-100 border border-base-200 rounded-xl shadow-sm">
        <table class="table table-sm">
            <thead><tr><th>Dòng</th><th>Họ tên</th><th>Email</th><th>Phòng ban</th><th>Trạng thái</th></tr></thead>
            <tbody>
                @forelse(($batch->staging_rows ?? $batch->error_report ?? []) as $row)
                    <tr class="{{ ($row['valid'] ?? false) === false ? 'bg-error/5' : '' }}">
                        <td>{{ $row['row_number'] }}</td>
                        <td class="text-sm">{{ $row['data']['legal_name'] ?? '—' }}</td>
                        <td class="text-sm">{{ $row['data']['email'] ?? '—' }}</td>
                        <td class="text-sm">{{ $row['data']['department_code'] ?? '—' }}</td>
                        <td>
                            @if(isset($row['valid']) && $row['valid'])
                                <span class="badge badge-success badge-xs">Hợp lệ</span>
                            @else
                                <span class="badge badge-error badge-xs" title="{{ implode('; ', $row['errors'] ?? []) }}">{{ implode('; ', $row['errors'] ?? []) }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-base-content/40 py-6">Không còn dữ liệu preview (đã commit, staging đã giải phóng).</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection

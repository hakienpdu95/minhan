@extends('layouts.backend')
@section('title', 'Trạng thái rút đồng ý')

@section('content')
@php($labels = collect(\App\Enums\DataCategory::cases())->mapWithKeys(fn ($case) => [$case->value => $case->label()]))
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Trạng thái rút đồng ý</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Chỉ cho biết ai đã rút, ở đơn vị nào và theo phiếu nào. Không có điểm, cấp độ hay minh chứng. Mỗi lần mở trang này đều được ghi nhật ký.</p>
</div>
<section class="card bg-base-100 border border-base-200" aria-label="Danh sách">
    <form method="GET" class="flex flex-wrap items-end gap-3 p-4">
        <label class="flex flex-col grow sm:max-w-sm"><span class="text-xs font-medium mb-1">Họ tên hoặc mã phiếu đồng ý</span>
            <input type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}" autocomplete="off" class="input input-bordered input-sm w-full"></label>
        <button class="btn btn-sm">Tìm</button>
    </form>
    <div class="overflow-x-auto border-t border-base-200">
        <table class="table table-sm">
            <thead><tr><th>Người</th><th>Đơn vị</th><th>Mục đích</th><th>Phần đã rút</th><th>Ngày rút</th><th>Phiếu yêu cầu rút</th><th>Người ghi nhận</th></tr></thead>
            <tbody>
                @forelse ($consents as $consent)
                @php($log = $logs->get($consent->id))
                @php($parts = $log?->context_map ?? [])
                <tr>
                    <td class="font-medium">{{ $consent->person->full_name }}</td>
                    <td>{{ $consent->organization->name }}</td>
                    <td>{{ $consent->purpose->label() }}</td>
                    <td>{{ $consent->withdrawn_at ? 'Toàn bộ' : $consent->scopes->where('is_allowed', false)->map(fn ($scope) => $labels[$scope->data_category->value])->join(', ') }}</td>
                    <td class="whitespace-nowrap">{{ ($consent->withdrawn_at ?? $log?->created_at)?->format('H:i d/m/Y') }}</td>
                    <td>{{ $parts['reference'] ?? null ?: 'Tự rút trên tài khoản' }}</td>
                    <td>{{ $log?->causer?->name ?? 'Không rõ' }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center text-base-content/70 py-8">{{ request('q') ? 'Không có ai khớp.' : 'Chưa có ai rút đồng ý.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<div class="mt-4">{{ $consents->links() }}</div>
@endsection

@extends('layouts.backend')
@section('title', 'Chia sẻ thiết bị')

@section('content')
@php($number = fn ($n) => number_format((int) $n, 0, ',', '.'))
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Chia sẻ thiết bị thực hành</h1>
    <p class="text-sm text-base-content/60 mt-0.5">Các cơ sở đào tạo cho nhau mượn thiết bị đã được Sở Nội vụ xác nhận.</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<div role="tablist" class="tabs tabs-border mb-4">
    @foreach ($tabs as $key => $label)<a role="tab" href="{{ route('backend.equipment-shares.index', ['tab' => $key]) }}" class="tab {{ $tab === $key ? 'tab-active' : '' }}">{{ $label }}</a>@endforeach
</div>

@if ($chosen)
<form method="POST" action="{{ route('backend.equipment-shares.book', $chosen) }}" class="card bg-base-100 shadow-sm border border-primary mb-5">
    @csrf
    <div class="card-body p-4 grid gap-3 items-end md:grid-cols-6">
        <h2 class="font-semibold md:col-span-6">Mượn: {{ $chosen->equipment->name }} của {{ $chosen->organization->name }}</h2>
        @if ($organizations)
        <label class="flex flex-col md:col-span-6"><span class="label-text text-xs font-medium mb-1">Cơ sở mượn</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn cơ sở</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Số lượng</span>
            <input type="number" name="quantity" value="{{ old('quantity', 1) }}" min="1" max="{{ $chosen->shared_quantity }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Từ ngày</span>
            <input type="date" name="starts_on" value="{{ old('starts_on') }}" min="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col md:col-span-2"><span class="label-text text-xs font-medium mb-1">Đến ngày</span>
            <input type="date" name="ends_on" value="{{ old('ends_on') }}" min="{{ today()->format('Y-m-d') }}" required class="input input-bordered input-sm w-full"></label>
        <label class="flex flex-col md:col-span-4"><span class="label-text text-xs font-medium mb-1">Mục đích sử dụng</span>
            <input type="text" name="purpose" value="{{ old('purpose') }}" maxlength="500" required class="input input-bordered input-sm w-full"></label>
        <div class="flex gap-2 justify-end md:col-span-2">
            <a href="{{ route('backend.equipment-shares.index') }}" class="btn btn-ghost btn-sm">Bỏ qua</a>
            <button class="btn btn-primary btn-sm">Gửi đơn mượn</button>
        </div>
    </div>
</form>
@endif

@if ($tab === 'catalog')
<form method="GET" class="flex gap-2 mb-3"><input type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Tìm tên thiết bị" aria-label="Tìm tên thiết bị" class="input input-bordered input-sm w-full max-w-xs"><button class="btn btn-sm">Tìm</button></form>
@endif

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        @if ($tab === 'catalog')
        <thead><tr><th>Thiết bị</th><th>Cơ sở</th><th>Ngành sử dụng</th><th class="text-right">Cho mượn</th><th class="text-right">Trống hôm nay</th><th>Điều kiện</th><th></th></tr></thead>
        <tbody>
            @forelse ($rows as $share)
            <tr>
                <td class="min-w-40">{{ $share->equipment->name }}</td>
                <td>{{ $share->organization->name }}</td>
                <td>{{ $share->equipment->academicMajor?->optionLabel() ?? 'Dùng chung' }}</td>
                <td class="text-right tabular-nums">{{ $number($share->shared_quantity) }}</td>
                <td class="text-right tabular-nums">{{ $number($share->shared_quantity - $share->peak(today(), today())) }}</td>
                <td class="text-xs">{{ $share->terms }}</td>
                <td class="text-right">@if ($manages && $share->organization_id !== $own)<a href="{{ route('backend.equipment-shares.index', ['share' => $share->id]) }}" class="btn btn-outline btn-xs">Mượn</a>@elseif ($share->organization_id === $own)<span class="text-xs text-base-content/60 whitespace-nowrap">Của bạn</span>@endif</td>
            </tr>
            @empty
            <tr><td colspan="7" class="text-center text-base-content/60 py-8">{{ $q === '' ? 'Chưa có thiết bị nào được chia sẻ.' : 'Không tìm thấy thiết bị phù hợp.' }}</td></tr>
            @endforelse
        </tbody>
        @elseif ($tab === 'bookings')
        <thead><tr><th>Thiết bị</th><th>Bên mượn</th><th>Bên cho mượn</th><th class="text-right">Số lượng</th><th>Thời gian</th><th>Mục đích</th><th>Trạng thái</th><th></th></tr></thead>
        <tbody>
            @forelse ($rows as ['booking' => $booking, 'may' => $may])
            <tr>
                <td class="min-w-40">{{ $booking->share->equipment->name }}</td>
                <td>{{ $booking->organization->name }}</td>
                <td>{{ $booking->provider->name }}</td>
                <td class="text-right tabular-nums">{{ $number($booking->quantity) }}</td>
                <td class="whitespace-nowrap">{{ $booking->starts_on->format('d/m/Y') }} – {{ $booking->ends_on->format('d/m/Y') }}</td>
                <td class="text-xs">{{ $booking->purpose }}</td>
                <td>@include('backend.partials.exchange-status', ['request' => $booking])</td>
                <td class="text-right">@include('backend.partials.exchange-actions', ['request' => $booking, 'may' => $may, 'route' => 'backend.equipment-shares.bookings'])</td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-center text-base-content/60 py-8">Chưa có đơn mượn nào.</td></tr>
            @endforelse
        </tbody>
        @else
        <thead><tr>@if ($own === null)<th>Cơ sở</th>@endif<th>Thiết bị</th><th>Kỳ</th><th class="text-right">Dùng được</th><th>Cho mượn</th></tr></thead>
        <tbody>
            @forelse ($rows as $row)
            <tr>
                @if ($own === null)<td>{{ $row->organization->name }}</td>@endif
                <td class="min-w-40">{{ $row->name }}@if ($row->share)<span class="badge badge-sm ml-2 {{ $row->share->is_open ? 'badge-success' : 'badge-ghost' }}">{{ $row->share->is_open ? 'Đang chia sẻ' : 'Đã ngừng' }}</span>@endif</td>
                <td>{{ $row->period->code }}</td>
                <td class="text-right tabular-nums">{{ $row->usable_quantity === null ? 'Chưa kiểm kê' : $number($row->usable_quantity) }}</td>
                <td>
                    @if ($row->usable_quantity)
                    <form method="POST" action="{{ route('backend.equipment-shares.share', $row) }}" class="flex flex-wrap gap-2 items-center">@csrf @method('PUT')
                        <input type="number" name="shared_quantity" value="{{ $row->share?->shared_quantity ?? $row->usable_quantity }}" min="1" max="{{ $row->usable_quantity }}" required aria-label="Số cho mượn" class="input input-bordered input-xs w-20">
                        <input type="text" name="terms" value="{{ $row->share?->terms }}" maxlength="500" placeholder="Điều kiện mượn" aria-label="Điều kiện mượn" class="input input-bordered input-xs w-56">
                        <button name="is_open" value="1" class="btn btn-primary btn-xs">{{ $row->share?->is_open ? 'Lưu' : 'Chia sẻ' }}</button>
                        @if ($row->share?->is_open)<button name="is_open" value="0" class="btn btn-ghost btn-xs">Ngừng</button>@endif
                    </form>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="5" class="text-center text-base-content/60 py-8">Chưa có thiết bị nào được Sở Nội vụ xác nhận. Khai thiết bị ở trang Dữ liệu đào tạo.</td></tr>
            @endforelse
        </tbody>
        @endif
    </table>
</div>
<div class="mt-4">{{ $rows->links() }}</div>
@endsection

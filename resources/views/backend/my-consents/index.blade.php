@extends('layouts.backend')
@section('title', 'Đồng ý của tôi')

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Đồng ý xử lý dữ liệu của tôi</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Bạn có thể rút lại bất cứ lúc nào, toàn bộ hoặc từng loại dữ liệu.</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>
@endif

@foreach ($pending as $unit)
<section class="card bg-base-100 border border-warning p-5 mb-4" aria-labelledby="unit-{{ $unit->id }}">
    <h2 id="unit-{{ $unit->id }}" class="font-semibold">{{ $unit->name }}: bạn chưa đồng ý Bản sao số năng lực</h2>
    <dl class="grid sm:grid-cols-[9rem_1fr] gap-x-4 gap-y-1.5 text-sm mt-3">
        <dt class="text-base-content/70">Dữ liệu được dùng</dt><dd>Minh chứng bạn nộp, kết quả chấm, cấp độ năng lực và phần còn thiếu so với vị trí.</dd>
        <dt class="text-base-content/70">Để làm gì</dt><dd>Đánh giá năng lực và chọn khóa đào tạo phù hợp cho bạn.</dd>
        <dt class="text-base-content/70">Ai xem được</dt><dd>Người quản lý, người xác minh và người chấm của đơn vị này. Cơ sở đào tạo không biết tên bạn.</dd>
        <dt class="text-base-content/70">Nếu không đồng ý</dt><dd>Đơn vị không nhận minh chứng và không chấm năng lực của bạn. Hồ sơ thống kê lao động không đổi.</dd>
    </dl>
    @if ($unit->blocked)
    <p class="alert alert-warning py-2 px-4 mt-4 text-sm">Chưa đồng ý được: hệ thống đang chạy thử, chỉ nhận tài khoản và đơn vị giả lập.</p>
    @else
    <form method="POST" action="{{ route('backend.my-consents.grant-twin') }}" class="flex flex-wrap items-center justify-between gap-3 mt-4">@csrf
        <input type="hidden" name="organization_id" value="{{ $unit->id }}">
        <label class="flex items-start gap-2 text-sm cursor-pointer"><input type="checkbox" name="agree" value="1" required class="checkbox checkbox-sm"><span>Tôi đã đọc và đồng ý. Tôi biết mình rút lại được bất cứ lúc nào.</span></label>
        <button class="btn btn-primary btn-sm">Đồng ý</button>
    </form>
    @endif
</section>
@endforeach

<div class="space-y-4">
    @forelse ($consents as $consent)
    @php($canWithdraw = $consent->statusLabel() === 'Đang hiệu lực' && $consent->legal_basis === \App\Enums\LegalBasis::Consent)
    <div class="card bg-base-100 shadow-sm border border-base-200">
        <div class="card-body p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="font-semibold">{{ $consent->purpose->label() }}</h2>
                    <p class="text-xs text-base-content/50">
                        {{ $consent->organization->name }} · {{ $consent->legal_basis->label() }} · Điều khoản {{ $consent->policy_version }}
                        · Từ {{ $consent->granted_at->format('d/m/Y') }}{{ $consent->expires_at ? ' đến ' . $consent->expires_at->format('d/m/Y') : '' }}
                    </p>
                </div>
                <span class="badge badge-sm badge-outline">{{ $consent->statusLabel() }}</span>
            </div>
            <ul class="divide-y divide-base-200 text-sm">
                @foreach ($consent->scopes as $scope)
                <li class="flex items-center justify-between py-2">
                    <span class="{{ $scope->is_allowed ? '' : 'line-through text-base-content/40' }}">{{ $scope->data_category->label() }}</span>
                    @if ($canWithdraw && $scope->is_allowed)
                    <form method="POST" action="{{ route('backend.my-consents.withdraw', $consent) }}">@csrf
                        <input type="hidden" name="category" value="{{ $scope->data_category->value }}">
                        <button class="btn btn-ghost btn-xs">Rút lại</button></form>
                    @endif
                </li>
                @endforeach
            </ul>
            @if ($canWithdraw)
            <form method="POST" action="{{ route('backend.my-consents.withdraw', $consent) }}" onsubmit="return confirm('Rút lại toàn bộ đồng ý này?')" class="text-right">@csrf
                <button class="btn btn-outline btn-error btn-sm">Rút lại toàn bộ</button></form>
            @endif
        </div>
    </div>
    @empty
    @if ($pending->isEmpty())<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70">Bạn chưa có ghi nhận đồng ý nào. Khi bạn thuộc một đơn vị, mục để đồng ý sẽ hiện ở đây.</div>@endif
    @endforelse
</div>
@endsection

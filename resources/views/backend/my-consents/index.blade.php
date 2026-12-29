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
    <div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/50">Bạn chưa có ghi nhận đồng ý nào.</div>
    @endforelse
</div>
@endsection

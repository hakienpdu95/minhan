@extends('layouts.backend')
@section('title', 'Phiếu đồng ý giấy')

@section('content')
@include('backend.partials.data-process')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Phiếu đồng ý giấy</h1>
    <p class="text-sm text-base-content/50 mt-0.5">Ghi nhận thay cho người lao động không có tài khoản, đúng theo phiếu họ đã ký.</p>
</div>

<div class="alert alert-warning py-2 px-4 mb-4 text-sm">
    Mẫu điều khoản chính thức chưa được duyệt và hệ thống chưa nhận dữ liệu thật: chỉ nhập số định danh giả lập bắt đầu bằng {{ \App\Support\RealDataGate::SYNTHETIC_PREFIX }}.
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<form method="POST" action="{{ route('backend.paper-consents.store') }}" autocomplete="off" class="card bg-base-100 shadow-sm border border-base-200 mb-5">
    @csrf
    <div class="card-body p-4">
        <div class="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
            @if ($organizations)
        <label class="form-control"><span class="label-text text-xs font-medium mb-1">Tổ chức</span>
            <select name="organization_id" required class="select select-bordered select-sm w-full"><option value="">Chọn tổ chức</option>
                @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
            </select></label>
        @endif
            <label class="form-control"><span class="label-text text-xs font-medium mb-1">Họ và tên</span>
                <input name="full_name" value="{{ old('full_name') }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
            <label class="form-control"><span class="label-text text-xs font-medium mb-1">Số định danh cá nhân</span>
                <input name="national_id" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12" title="12 chữ số" class="input input-bordered input-sm w-full"></label>
            <label class="form-control"><span class="label-text text-xs font-medium mb-1">Mã phiếu</span>
                <input name="proof_reference" value="{{ old('proof_reference') }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
            <label class="form-control"><span class="label-text text-xs font-medium mb-1">Ngày ký</span>
                <input type="date" name="signed_on" value="{{ old('signed_on') }}" required max="{{ today()->toDateString() }}" class="input input-bordered input-sm w-full"></label>
            <label class="form-control"><span class="label-text text-xs font-medium mb-1">Hết hạn (nếu phiếu có ghi)</span>
                <input type="date" name="expires_on" value="{{ old('expires_on') }}" min="{{ today()->addDay()->toDateString() }}" class="input input-bordered input-sm w-full"></label>
        </div>
        <fieldset class="mt-2">
            <legend class="label-text text-xs font-medium mb-2">Nhóm dữ liệu người lao động đã đánh dấu đồng ý</legend>
            <div class="flex flex-wrap gap-x-6 gap-y-2">
                @foreach (\App\Enums\DataCategory::cases() as $category)
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="categories[]" value="{{ $category->value }}" class="checkbox checkbox-sm"
                           @checked(in_array($category->value, (array) old('categories', []), true))
                           @required($category === \App\Enums\DataCategory::NationalId)>
                    {{ $category->label() }}@if ($category === \App\Enums\DataCategory::NationalId) <span class="text-xs text-base-content/50">(bắt buộc)</span>@endif
                </label>
                @endforeach
            </div>
        </fieldset>
        <div class="text-right"><button class="btn btn-primary btn-sm">Ghi nhận phiếu</button></div>
    </div>
</form>

<div class="card bg-base-100 shadow-sm border border-base-200 overflow-x-auto">
    <table class="table table-sm">
        <thead><tr><th>Người lao động</th><th>Mã phiếu</th><th>Hiệu lực</th><th>Nhóm dữ liệu</th><th>Trạng thái</th><th>Rút lại theo yêu cầu</th></tr></thead>
        <tbody>
            @forelse ($consents as $consent)
            @php($allowed = $consent->scopes->where('is_allowed', true))
            <tr>
                <td><p class="font-medium">{{ $consent->person->full_name }}</p>
                    @if ($consent->withdrawn_at === null)<p class="text-xs text-base-content/50">{{ $consent->person->identifiers->first()?->masked() }}</p>@endif</td>
                <td class="text-xs">{{ $consent->proof_reference }}</td>
                <td class="text-xs whitespace-nowrap">{{ $consent->granted_at->format('d/m/Y') }}{{ $consent->expires_at ? ' – ' . $consent->expires_at->format('d/m/Y') : '' }}</td>
                <td class="text-xs">{{ $allowed->map(fn ($s) => $s->data_category->label())->join(', ') ?: '—' }}</td>
                <td><span class="badge badge-sm badge-outline whitespace-nowrap">{{ $consent->statusLabel() }}</span></td>
                <td>
                    @if ($consent->statusLabel() === 'Đang hiệu lực' && $consent->legal_basis === \App\Enums\LegalBasis::Consent)
                    <form method="POST" action="{{ route('backend.paper-consents.withdraw', $consent) }}" class="flex gap-1"
                          onsubmit="return confirm('Ghi nhận rút lại đồng ý?')">@csrf
                        <select name="category" aria-label="Nhóm dữ liệu rút lại" class="select select-bordered select-xs w-32">
                            <option value="">Toàn bộ</option>
                            @foreach ($allowed as $scope)<option value="{{ $scope->data_category->value }}">{{ $scope->data_category->label() }}</option>@endforeach
                        </select>
                        <input name="reference" required maxlength="255" placeholder="Mã phiếu yêu cầu" aria-label="Mã phiếu yêu cầu" class="input input-bordered input-xs w-32">
                        <button class="btn btn-ghost btn-xs">Rút lại</button>
                    </form>
                    @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="6" class="text-center text-base-content/50 py-8">Chưa có phiếu nào.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="mt-4">{{ $consents->links() }}</div>
@endsection

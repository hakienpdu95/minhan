@extends('layouts.backend')
@section('title', 'Ghi nhận phiếu đồng ý')

@section('crumb', 'Ghi nhận phiếu')

@section('content')
@include('backend.partials.data-process')
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Ghi nhận phiếu đồng ý</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Ghi đúng theo phiếu người lao động đã ký. Nếu người này đang có phiếu còn hiệu lực, phiếu mới sẽ thay phiếu cũ.</p>
</div>

<div class="alert alert-warning py-2 px-4 mb-4 text-sm">
    Mẫu điều khoản chính thức chưa được duyệt và hệ thống chưa nhận dữ liệu thật: chỉ nhập số định danh giả lập bắt đầu bằng {{ \App\Support\RealDataGate::SYNTHETIC_PREFIX }}.
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@php
    $field = fn (string $name) => 'input input-bordered input-sm w-full' . ($errors->has($name) ? ' input-error' : '');
    $must  = new \Illuminate\Support\HtmlString('<span class="text-error" aria-hidden="true">*</span>');
@endphp
<form method="POST" action="{{ route('backend.paper-consents.store') }}" autocomplete="off" class="card bg-base-100 border border-base-200 max-w-4xl divide-y divide-base-200">
    @csrf
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Người ký</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">1. Người ký</h2>
        <div class="grid gap-4 grid-cols-1 sm:grid-cols-2">
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Họ và tên {{ $must }}</span>
                <input name="full_name" value="{{ old('full_name') }}" required maxlength="255" class="{{ $field('full_name') }}"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Số định danh cá nhân {{ $must }}</span>
                <input name="national_id" required inputmode="numeric" pattern="[0-9]{12}" maxlength="12" title="12 chữ số" placeholder="12 chữ số" class="{{ $field('national_id') }}"></label>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Phiếu</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">2. Phiếu</h2>
        <div class="grid gap-4 grid-cols-1 sm:grid-cols-3">
            @if ($organizations)
            <div class="flex flex-col sm:col-span-3"><label for="organization_id" class="text-xs font-medium mb-1">Tổ chức được đồng ý {{ $must }}</label>
                <select id="organization_id" name="organization_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn tổ chức</option>
                    @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
                </select></div>
            @endif
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Mã phiếu {{ $must }}</span>
                <input name="proof_reference" value="{{ old('proof_reference') }}" required maxlength="255" class="{{ $field('proof_reference') }}"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Ngày ký {{ $must }}</span>
                <input name="signed_on" value="{{ old('signed_on') }}" required placeholder="Chọn ngày" class="{{ $field('signed_on') }} fp-init"></label>
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Hết hạn</span>
                <input name="expires_on" value="{{ old('expires_on') }}" placeholder="Để trống nếu phiếu không ghi" class="{{ $field('expires_on') }} fp-init"></label>
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Dữ liệu được đồng ý cho dùng</legend>
        <h2 class="font-semibold mb-1" aria-hidden="true">3. Dữ liệu được đồng ý cho dùng</h2>
        <p class="text-xs text-base-content/70 mb-3">Chỉ đánh dấu ô người lao động đã đánh dấu trên phiếu. Dùng cho: {{ mb_strtolower(\App\Enums\ConsentPurpose::LaborStatistics->label()) }}.</p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach ([['NationalId', 'Bắt buộc, để gắn phiếu với đúng người'], ['LaborProfile', 'Cần có thì mới nhập được hồ sơ lao động'], ['Ethnicity', 'Dữ liệu nhạy cảm'], ['Disability', 'Dữ liệu nhạy cảm']] as [$name, $note])
            @php($category = constant(\App\Enums\DataCategory::class . "::{$name}"))
            <label class="flex items-start gap-3 rounded-lg border border-base-200 p-3 cursor-pointer hover:border-primary">
                <input type="checkbox" name="categories[]" value="{{ $category->value }}" class="checkbox checkbox-sm mt-0.5"
                       @checked(in_array($category->value, (array) old('categories', []), true)) @required($name === 'NationalId')>
                <span class="text-sm"><span class="font-medium">{{ $category->label() }}</span><span class="block text-xs text-base-content/70">{{ $note }}</span></span>
            </label>
            @endforeach
        </div>
    </fieldset>
    <div class="flex flex-wrap justify-end gap-2 p-4">
        <a href="{{ route('backend.paper-consents.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button name="next" value="another" class="btn btn-outline btn-sm">Lưu và ghi phiếu khác</button>
        @if ($mayEnter)<button name="next" value="profile" class="btn btn-primary btn-sm">Lưu và nhập hồ sơ</button>
        @else<button class="btn btn-primary btn-sm">Lưu phiếu</button>@endif
    </div>
</form>
@endsection

@extends('layouts.backend')
@section('title', 'Ghi phiếu đồng ý Bản sao số')

@section('crumb', 'Ghi nhận phiếu')

@section('content')
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">Ghi phiếu đồng ý Bản sao số</h1>
    <p class="text-sm text-base-content/70 mt-0.5 max-w-prose">Phiếu này ký riêng, không thay phiếu thống kê lao động. Người lao động không đồng ý thì phần thống kê vẫn giữ nguyên.</p>
</div>

<div class="alert alert-warning py-2 px-4 mb-4 text-sm">Mẫu điều khoản chính thức chưa được duyệt và hệ thống chưa nhận dữ liệu thật: chỉ ghi được phiếu của người giả lập ở đơn vị giả lập.</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm"><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif

@if ($organizations)
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4 max-w-4xl">
    <div class="flex flex-col grow"><label for="organization" class="text-xs font-medium mb-1">Đơn vị được đồng ý</label>
        <select id="organization" name="organization_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chọn đơn vị</option>
            @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected($organization?->id === $item->id)>{{ $item->name }}</option>@endforeach
        </select></div>
    <button class="btn btn-sm">Chọn</button>
</form>
@endif

@if ($organization)
<form method="POST" action="{{ route('backend.paper-consents.store-twin') }}" autocomplete="off" class="card bg-base-100 border border-base-200 max-w-4xl p-5 grid gap-4 sm:grid-cols-3">
    @csrf
    @if ($organizations)<input type="hidden" name="organization_id" value="{{ $organization->id }}">@endif
    <div class="flex flex-col sm:col-span-3"><label for="person_id" class="text-xs font-medium mb-1">Người ký phiếu, thuộc {{ $organization->name }}</label>
        <select id="person_id" name="person_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn người</option>
            @foreach ($people as $person)<option value="{{ $person->id }}" @selected(old('person_id', $selected) === $person->id)>{{ $person->full_name }}{{ $person->merged_into_person_id ? ' (dòng đã gộp, mã ' . $person->id . ')' : '' }}</option>@endforeach
        </select>
        <p class="text-xs text-base-content/70 mt-1">Người có hồ sơ đã gộp thì mỗi dòng cần phiếu riêng, vì đồng ý không lan giữa các dòng. Người có tài khoản có thể tự đồng ý ở mục "Đồng ý của tôi", không cần phiếu giấy.</p></div>
    <label class="flex flex-col"><span class="text-xs font-medium mb-1">Mã phiếu</span>
        <input name="proof_reference" value="{{ old('proof_reference') }}" required maxlength="255" class="input input-bordered input-sm w-full"></label>
    <label class="flex flex-col"><span class="text-xs font-medium mb-1">Ngày ký</span>
        <input name="signed_on" value="{{ old('signed_on') }}" required placeholder="Chọn ngày" class="input input-bordered input-sm w-full fp-init"></label>
    <label class="flex flex-col"><span class="text-xs font-medium mb-1">Hết hạn</span>
        <input name="expires_on" value="{{ old('expires_on') }}" placeholder="Để trống nếu phiếu không ghi" class="input input-bordered input-sm w-full fp-init"></label>
    <p class="text-sm sm:col-span-3">Dữ liệu được đồng ý cho dùng: <strong>{{ mb_strtolower(\App\Enums\DataCategory::Competency->label()) }}</strong>, gồm minh chứng, kết quả chấm, cấp độ và khoảng cách.</p>
    <div class="sm:col-span-3 flex justify-end gap-2">
        <a href="{{ route('backend.twin-consents.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
        <button class="btn btn-sm {{ $missing > 1 ? '' : 'btn-primary' }}">Lưu phiếu</button>
        @if ($missing > 1)<button name="next" value="another" class="btn btn-primary btn-sm">Lưu và chọn người tiếp theo</button>@endif
    </div>
</form>
@endif
<x-form-widgets />
@endsection

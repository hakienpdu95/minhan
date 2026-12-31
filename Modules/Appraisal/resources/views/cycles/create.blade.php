@extends('layouts.backend')
@section('title', 'Tạo đợt đánh giá')

@section('content')
<div class="max-w-3xl">

<div class="flex items-start justify-between gap-4 mb-5">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo đợt đánh giá năng lực</h1>
        <p class="text-sm text-base-content/70 mt-1">Một đợt gom việc chấm năng lực của nhiều người trong cùng một khoảng thời gian, theo yêu cầu của vị trí mỗi người đang giữ.</p>
        <p class="text-sm text-base-content/70 mt-1">Sau khi tạo: phân công người chấm, chấm từng phiếu theo minh chứng, rồi chốt phiếu. Phiếu chốt cập nhật Bản sao số và là căn cứ phân tích khoảng cách.</p>
    </div>
    <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm shrink-0">Quay lại</a>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

<form method="POST" action="{{ route('backend.appraisal-cycles.store') }}" class="card bg-base-100 shadow-sm border border-base-200"
      x-data="{ all: {{ Js::from((object) $readiness) }}, unit: {{ Js::from($isGlobalManager ? (old('organization_id') ?? '') : ($organization?->id ?? '')) }}, get now() { return this.all[this.unit] ?? { people: 0, without_profile: 0, without_consent: 0, ready: 0 } } }">
    @csrf
    <div class="card-body space-y-5">

        <div>
            @if ($isGlobalManager)
            <label for="organization_id" class="block font-medium text-sm mb-1.5">Đơn vị được đánh giá <span class="text-error">*</span></label>
            <select name="organization_id" id="organization_id" x-model="unit" required class="select select-bordered select-sm w-full @error('organization_id') select-error @enderror">
                <option value="">Chọn đơn vị</option>
                @foreach ($organizations as $org)<option value="{{ $org->id }}" @selected(old('organization_id') === $org->id)>{{ $org->name }}</option>@endforeach
            </select>
            @else
            <p class="text-sm">Đơn vị được đánh giá: <strong>{{ $organization?->name }}</strong></p>
            @endif

            <div x-show="unit" class="mt-2 rounded-lg bg-base-200 p-3 text-sm">
                <p x-show="now.people === 0">Đơn vị chưa có thành viên nào nên chưa phân công được ai.</p>
                <p x-show="now.people"><strong x-text="now.ready"></strong> trên <span x-text="now.people"></span> người của đơn vị đủ điều kiện để phân công.</p>
                <ul class="list-disc list-inside mt-1 text-base-content/70">
                    <li x-show="now.without_profile"><span x-text="now.without_profile"></span> người chưa có vị trí, hoặc vị trí chưa có hồ sơ và khung năng lực đang hiệu lực.</li>
                    <li x-show="now.without_consent"><span x-text="now.without_consent"></span> người chưa đồng ý cho dùng thông tin năng lực.</li>
                </ul>
                <p x-show="now.people && now.ready === 0" class="mt-1 text-error">Vẫn tạo được đợt, nhưng chưa phân công được ai cho tới khi bổ sung các phần trên.</p>
            </div>
        </div>

        <div>
            <label for="name" class="block font-medium text-sm mb-1.5">Tên đợt <span class="text-error">*</span></label>
            <input id="name" type="text" name="name" value="{{ old('name') }}" maxlength="255" required class="input input-bordered input-sm w-full @error('name') input-error @enderror"
                   placeholder="VD: Đánh giá nhân viên kho, quý 1/2027">
            <p class="mt-1 text-xs text-base-content/70">Nêu nhóm người và thời gian, để người chấm nhận ra đúng đợt.</p>
        </div>

        <div class="grid sm:grid-cols-2 gap-4">
            <div>
                <label for="start_date" class="block font-medium text-sm mb-1.5">Bắt đầu <span class="text-error">*</span></label>
                <input id="start_date" name="start_date" value="{{ old('start_date', now()->toDateString()) }}" required class="input input-bordered input-sm w-full fp-init @error('start_date') input-error @enderror">
            </div>
            <div>
                <label for="end_date" class="block font-medium text-sm mb-1.5">Kết thúc</label>
                <input id="end_date" name="end_date" value="{{ old('end_date', now()->addMonth()->toDateString()) }}" class="input input-bordered input-sm w-full fp-init @error('end_date') input-error @enderror">
            </div>
            <p class="sm:col-span-2 -mt-2 text-xs text-base-content/70">Hạn chấm của mỗi phiếu phải nằm trong khoảng này.</p>
        </div>

        <div class="flex justify-end gap-2">
            <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Tạo và phân công người chấm</button>
        </div>
    </div>
</form>

</div>
@endsection

<x-form-widgets />

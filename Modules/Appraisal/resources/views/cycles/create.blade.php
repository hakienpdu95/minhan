@extends('layouts.backend')
@section('title', 'Tạo đợt đánh giá')

@section('content')

<div class="flex items-center justify-between mb-6">
    <div>
        <h1 class="text-2xl font-bold text-base-content">Tạo đợt đánh giá năng lực</h1>
        <p class="text-sm text-base-content/50 mt-0.5">Sau khi tạo, thêm phân công người chấm cho từng nhân sự ở bước tiếp theo</p>
    </div>
    <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>

@if($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">
        @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
    </ul>
</div>
@endif

<form method="POST" action="{{ route('backend.appraisal-cycles.store') }}" class="card bg-base-100 shadow-sm border border-base-200">
    @csrf
    <div class="card-body space-y-4">

        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tên đợt đánh giá <span class="text-error">*</span></span></label>
            <input type="text" name="name" value="{{ old('name') }}" class="input input-bordered input-sm w-full @error('name') input-error @enderror"
                   placeholder="VD: Đánh giá năng lực cuối năm 2026">
            @error('name')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        @if($isGlobalManager)
        <div class="form-control">
            <label class="label py-0 pb-1.5"><span class="label-text font-medium">Tổ chức <span class="text-error">*</span></span></label>
            <select name="organization_id" id="organization_id" class="select select-bordered select-sm w-full @error('organization_id') select-error @enderror">
                <option value="">— Chọn tổ chức —</option>
                @foreach($organizations as $org)
                <option value="{{ $org->id }}" {{ old('organization_id') == $org->id ? 'selected' : '' }}>{{ $org->name }}</option>
                @endforeach
            </select>
            @error('organization_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>
        @else
        <div class="alert alert-info py-2 px-3 text-xs">Đợt đánh giá sẽ thuộc tổ chức của bạn.</div>
        @endif

        <div class="form-control">
            <label class="label py-0 pb-1.5">
                <span class="label-text font-medium">Chiến dịch Pilot</span>
                <span class="label-text-alt text-xs text-base-content/40">Để trống nếu đây là đợt đánh giá định kỳ nội bộ, không thuộc Pilot</span>
            </label>
            <select name="campaign_id" id="campaign_id" class="select select-bordered select-sm w-full @error('campaign_id') select-error @enderror"
                    {{ $isGlobalManager ? 'disabled' : '' }}>
                <option value="">— Không thuộc chiến dịch nào —</option>
                @foreach($initialCampaigns as $c)
                <option value="{{ $c->id }}" {{ old('campaign_id') == $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </select>
            @if($isGlobalManager)
            <p class="mt-1 text-xs text-base-content/40">Chọn tổ chức trước để nạp danh sách chiến dịch.</p>
            @endif
            @error('campaign_id')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày bắt đầu <span class="text-error">*</span></span></label>
                <input type="date" name="start_date" value="{{ old('start_date') }}" class="input input-bordered input-sm w-full @error('start_date') input-error @enderror">
                @error('start_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-control">
                <label class="label py-0 pb-1.5"><span class="label-text font-medium">Ngày kết thúc</span></label>
                <input type="date" name="end_date" value="{{ old('end_date') }}" class="input input-bordered input-sm w-full @error('end_date') input-error @enderror">
                @error('end_date')<p class="mt-1 text-xs text-error">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
            <a href="{{ route('backend.appraisal-cycles.index') }}" class="btn btn-ghost btn-sm">Hủy</a>
            <button type="submit" class="btn btn-primary btn-sm">Tạo đợt đánh giá</button>
        </div>

    </div>
</form>

@if($isGlobalManager)
<script>
(function () {
    const orgSelect      = document.getElementById('organization_id');
    const campaignSelect = document.getElementById('campaign_id');
    const campaignsUrl   = @json(route('backend.appraisal-cycles.campaigns-for-organization'));

    orgSelect?.addEventListener('change', function () {
        campaignSelect.innerHTML = '<option value="">— Đang tải... —</option>';
        campaignSelect.disabled = true;

        if (!this.value) {
            campaignSelect.innerHTML = '<option value="">— Không thuộc chiến dịch nào —</option>';
            return;
        }

        fetch(campaignsUrl + '?organization_id=' + encodeURIComponent(this.value), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((r) => r.json())
            .then((data) => {
                let html = '<option value="">— Không thuộc chiến dịch nào —</option>';
                (data.campaigns || []).forEach((c) => {
                    html += '<option value="' + c.id + '">' + c.name + '</option>';
                });
                campaignSelect.innerHTML = html;
                campaignSelect.disabled = false;
            })
            .catch(() => {
                campaignSelect.innerHTML = '<option value="">— Không tải được danh sách —</option>';
            });
    });
})();
</script>
@endif

@endsection

@extends('layouts.backend')
@php
    $offerings = $type === 'offerings';
    $name      = $record ? ($offerings ? $record->academicMajor->name : $record->name) : null;
    $new       = $offerings ? 'Thêm ngành đang dạy' : 'Thêm thiết bị thực hành';
@endphp
@section('title', $record ? 'Sửa: ' . $name : $new)

@section('crumb', $name ?? $new)

@section('content')
@include('backend.partials.data-process')
@php
    $value = fn (string $field) => old($field, $record?->{$field});
    $class = fn (string $field) => 'input input-bordered input-sm w-full' . ($errors->has($field) ? ' input-error' : '');
    $must  = new \Illuminate\Support\HtmlString('<span class="text-error" aria-hidden="true">*</span>');
@endphp
<div class="mb-4">
    <h1 class="text-2xl font-bold text-base-content">{{ $record ? 'Sửa: ' . $name : $new }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">@if ($record){{ $record->organization->name }}{{ $offerings ? ', trình độ ' . mb_strtolower($record->academicMajor->levelLabel()) . '. Muốn đổi ngành thì xóa dòng này và thêm ngành khác' : '' }}.@else{{ $offerings ? 'Mỗi ngành ở mỗi trình độ khai một lần trong kỳ.' : 'Mỗi tên thiết bị khai một lần trong kỳ, ghi tổng số lượng.' }} Ghi vào {{ $period?->name }}.@endif</p>
</div>

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-4 text-sm">
    <div><ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    @if ($existing)<a href="{{ route('backend.training-data.show', [$type, $existing]) }}" class="link font-medium">Mở dòng đã có</a>@endif</div>
</div>
@endif

@if (! $record && $period?->status !== \App\Enums\ReportingPeriodStatus::Draft)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Kỳ này không nhận số liệu. Hãy chọn một kỳ đang nhập ở phía trên.</p>
@else
<form id="training-form" method="POST" autocomplete="off" class="card bg-base-100 border border-base-200 max-w-4xl divide-y divide-base-200"
      action="{{ $record ? route('backend.training-data.update', [$type, $record]) : route('backend.training-data.store', $type) }}">
    @csrf
    @if ($record) @method('PUT') @else <input type="hidden" name="period_id" value="{{ $period->id }}"> @endif
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">{{ $offerings ? 'Ngành và nghề' : 'Thiết bị' }}</legend>
        <h2 class="font-semibold mb-3" aria-hidden="true">{{ $offerings ? 'Ngành và nghề' : 'Thiết bị' }}</h2>
        <div class="grid gap-4 grid-cols-1">
            @if ($organizations)
            <div class="flex flex-col min-w-0"><label for="organization_id" class="text-xs font-medium mb-1">Cơ sở đào tạo {{ $must }}</label>
                <select id="organization_id" name="organization_id" required class="select select-bordered select-sm w-full ts-init"><option value="">Chọn tổ chức</option>
                    @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected(old('organization_id') === $item->id)>{{ $item->name }}</option>@endforeach
                </select></div>
            @endif
            @unless ($offerings)
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">Tên thiết bị {{ $must }}</span>
                <input type="text" name="name" value="{{ $value('name') }}" maxlength="255" required placeholder="Ví dụ: Máy tiện CNC" class="{{ $class('name') }}"></label>
            @endunless
            @unless ($offerings && $record)
            <div class="flex flex-col min-w-0"><label for="academic_major_id" class="text-xs font-medium mb-1">@if ($offerings)Ngành, nghề đào tạo {{ $must }}@else Ngành sử dụng @endif</label>
                <select id="academic_major_id" name="academic_major_id" class="select select-bordered select-sm w-full" data-ts-remote-url="{{ route('backend.api.academic-majors.options', ['level' => 'any']) }}">
                    <option value="">Gõ mã hoặc tên ngành</option>
                    @if ($major)<option value="{{ $major->id }}" selected>{{ $major->optionLabel() }}</option>@endif
                </select>
                <span class="text-xs text-base-content/70 mt-1">{{ $offerings ? 'Trình độ ghi trong ngoặc: cùng tên ngành nhưng khác trình độ là hai ngành.' : 'Bỏ trống nếu nhiều ngành dùng chung.' }}</span></div>
            @endunless
            @if ($offerings)
            <div class="flex flex-col min-w-0"><label for="job_category_id" class="text-xs font-medium mb-1">Nghề người học ra làm</label>
                <select id="job_category_id" name="job_category_id" class="select select-bordered select-sm w-full ts-init">
                    <option value="">Chưa xác định</option>
                    @foreach ($jobs as $job)<option value="{{ $job->id }}" @selected($value('job_category_id') === $job->id)>{{ $job->code }} – {{ $job->name }}</option>@endforeach
                </select>
                <span class="text-xs text-base-content/70 mt-1">Có nghề thì ngành này mới được so với nhu cầu tuyển dụng và nhận được đơn đặt hàng đào tạo.</span></div>
            @endif
        </div>
    </fieldset>
    <fieldset class="p-5 min-w-0">
        <legend class="sr-only">Số liệu trong kỳ</legend>
        <h2 class="font-semibold mb-1" aria-hidden="true">Số liệu trong kỳ</h2>
        <p class="text-xs text-base-content/70 mb-3">Chưa có số thì để trống, đừng ghi 0.</p>
        <div class="grid gap-4 grid-cols-1 sm:grid-cols-2">
            @foreach ($offerings ? ['enrollment_quota' => 'Chỉ tiêu tuyển sinh', 'graduates' => 'Số tốt nghiệp trong kỳ'] : ['quantity' => 'Số lượng hiện có', 'usable_quantity' => 'Còn sử dụng được'] as $field => $label)
            <label class="flex flex-col"><span class="text-xs font-medium mb-1">{{ $label }} @if ($field === 'quantity'){{ $must }}@endif</span>
                <input type="number" name="{{ $field }}" value="{{ $value($field) }}" min="0" max="999999" @required($field === 'quantity') @if ($field !== 'quantity') placeholder="Chưa có số liệu" @endif class="{{ $class($field) }}"></label>
            @endforeach
        </div>
    </fieldset>
    <div class="flex flex-wrap justify-end gap-2 p-4">
        <a href="{{ $record ? route('backend.training-data.show', [$type, $record]) : route('backend.training-data.index', ['type' => $type, 'period' => $period->id]) }}" class="btn btn-ghost btn-sm">Hủy</a>
        @unless ($record)<button name="next" value="another" class="btn btn-outline btn-sm">{{ $offerings ? 'Lưu và thêm ngành khác' : 'Lưu và thêm thiết bị khác' }}</button>@endunless
        <button class="btn btn-primary btn-sm">{{ $offerings ? 'Lưu ngành' : 'Lưu thiết bị' }}</button>
    </div>
</form>
@endif
@endsection

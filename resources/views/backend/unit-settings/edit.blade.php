@extends('layouts.backend')
@section('title', 'Cài đặt đơn vị')

@section('content')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">Cài đặt đơn vị{{ $unit ? ': ' . $unit->name : '' }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">Chỉ áp dụng cho đơn vị này, có hiệu lực ngay sau khi lưu.</p>
</div>

@if (session('success'))<div class="alert alert-success py-2 px-4 mb-4 text-sm max-w-2xl">{{ session('success') }}</div>@endif
@if ($errors->any())<div class="alert alert-error py-2 px-4 mb-4 text-sm max-w-2xl">{{ $errors->first() }}</div>@endif

@if ($organizations)
<form method="GET" class="flex flex-wrap items-end gap-2 mb-4 max-w-2xl">
    <div class="flex flex-col grow"><label for="organization" class="text-xs font-medium mb-1">Đơn vị</label>
        <select id="organization" name="organization_id" class="select select-bordered select-sm w-full ts-init"><option value="">Chọn đơn vị</option>
            @foreach ($organizations as $item)<option value="{{ $item->id }}" @selected($unit?->id === $item->id)>{{ $item->name }}</option>@endforeach</select></div>
    <button class="btn btn-sm">Xem</button>
</form>
@endif

@if ($unit)
<form method="POST" action="{{ route('backend.unit-settings.update') }}" class="card bg-base-100 border border-base-200 max-w-2xl p-5">@csrf @method('PUT')
    @if ($organizations)<input type="hidden" name="organization_id" value="{{ $unit->id }}">@endif
    <fieldset>
        <legend class="font-semibold mb-3">Ai được nộp minh chứng</legend>
        @foreach (\Modules\Evidence\Support\EvidenceSubmissionPolicy::LABELS as $value => [$label, $note])
        <label class="flex items-start gap-3 py-2 cursor-pointer"><input type="radio" name="submission_policy" value="{{ $value }}" @checked($policy === $value) class="radio radio-sm mt-0.5">
            <span class="text-sm"><span class="font-medium">{{ $label }}</span><span class="block text-base-content/70">{{ $note }}</span></span></label>
        @endforeach
    </fieldset>
    <div class="flex justify-end mt-4"><button class="btn btn-primary btn-sm">Lưu</button></div>
</form>
@else
<div class="card bg-base-100 border border-base-200 p-8 text-center text-base-content/70 max-w-2xl">Chọn đơn vị để xem cài đặt.</div>
@endif
<x-form-widgets />
@endsection

@extends('layouts.backend')
@section('title', $profile->exists ? 'Sửa hồ sơ lao động' : 'Nhập hồ sơ lao động')

@section('crumb', $profile->exists ? $profile->person->full_name : 'Nhập hồ sơ')

@section('content')
@include('backend.partials.data-process')
<div class="mb-5">
    <h1 class="text-2xl font-bold text-base-content">{{ $profile->exists ? 'Sửa: ' . $profile->person->full_name : ($consent ? 'Nhập hồ sơ: ' . $consent->person->full_name : 'Nhập hồ sơ lao động') }}</h1>
    <p class="text-sm text-base-content/70 mt-0.5">@if ($profile->exists){{ $overview->sentence() }}@elseif ($consent)Theo phiếu đồng ý {{ $consent->proof_reference }}, số định danh {{ $consent->person->identifiers->first()?->masked() }}. Ghi vào {{ $period?->name }}.@else Người lao động phải có phiếu đồng ý còn hiệu lực. Ghi vào {{ $period?->name }}.@endif</p>
</div>

@if ($profile->exists)@include('backend.labor-profiles._missing')@endif

@if ($errors->any())
<div class="alert alert-error py-3 px-4 mb-5 text-sm">
    <ul class="list-disc list-inside">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
</div>
@endif

@if (! $profile->exists && $period?->status !== \App\Enums\ReportingPeriodStatus::Draft)
<p class="card bg-base-100 border border-base-200 p-6 text-sm">Kỳ này không nhận số liệu. Hãy chọn một kỳ đang nhập ở phía trên.</p>
@else
@include('backend.labor-profiles._form')
@endif
@endsection

@extends('layouts.backend')
@section('title', 'Phiếu đánh giá')

@section('content')
<div class="card bg-base-100 border border-base-200 max-w-2xl p-6">
    <h1 class="text-xl font-bold mb-2">Không xem được phiếu này</h1>
    <p class="text-sm">{{ \App\Support\TwinConsent::MISSING }} Phiếu không nộp, không chốt được nữa.</p>
    @if ($errors->any())<p class="text-sm text-error mt-2">{{ $errors->first() }}</p>@endif
    <div class="flex flex-wrap gap-2 mt-4">
        <a href="{{ route('backend.appraisal-forms.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
        @if ($form->status->value !== 'voided' && (auth()->user()->can('appraisal.manage') || auth()->user()->can('appraisal.manage_own')))
        <form method="POST" action="{{ route('backend.appraisal-forms.void', $form) }}" onsubmit="return confirm('Hủy phiếu này?')">@csrf
            <button class="btn btn-error btn-outline btn-sm">Hủy phiếu</button></form>
        @endif
    </div>
</div>
@endsection

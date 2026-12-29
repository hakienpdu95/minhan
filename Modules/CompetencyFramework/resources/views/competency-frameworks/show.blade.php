@extends('layouts.backend')
@section('title', 'Nội dung khung — ' . $framework->code)

@section('content')
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold">{{ $framework->name }} <span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span></h1>
        <p class="text-sm text-base-content/60 font-mono">{{ $framework->code }} · {{ $framework->version }}</p>
    </div>
    <a href="{{ route('backend.competency-frameworks.edit', $framework) }}" class="btn btn-ghost btn-sm">Quay lại</a>
</div>
@include('competencyframework::competency-frameworks._filters', ['action' => route('backend.competency-frameworks.show', $framework)])
<p class="text-sm mb-3">{{ $standards->total() }} Bộ chuẩn</p>
@foreach ($standards as $standard)
@include('competencyframework::competency-frameworks._standard')
@endforeach
<div class="mt-4">{{ $standards->links() }}</div>
@endsection

@extends('layouts.public')
@section('title', 'Tra cứu khung năng lực')

@section('nav')
@auth
@can('viewAny', \Modules\CompetencyFramework\Models\CompetencyFramework::class)<a class="btn btn-ghost btn-sm" href="{{ route('backend.competency-frameworks.index') }}">Quản lý khung</a>@endcan
<a class="btn btn-ghost btn-sm" href="{{ route('backend.dashboard') }}">Trang chủ</a>
@endauth
@endsection

@section('content')
<h1 class="text-2xl font-bold">Tra cứu khung năng lực</h1>
<p class="text-sm text-base-content/70 mt-0.5 mb-5">Chỉ hiện khung đã được duyệt và đang hiệu lực.</p>

@if ($framework === null)
<div class="card bg-base-100 border border-base-200 p-8 text-center">
    <p class="font-medium">{{ $frameworks->isEmpty() ? 'Chưa có khung năng lực nào đang hiệu lực.' : 'Khung này không còn hiệu lực hoặc không tồn tại.' }}</p>
    @if ($frameworks->isNotEmpty())<p class="mt-2"><a class="link" href="{{ route('open-frameworks.index') }}">Xem khung đang hiệu lực</a></p>@endif
</div>
@else
<div class="card bg-base-100 border border-base-200 p-4 mb-5">
    <h2 class="font-semibold text-lg">{{ $framework->name }}</h2>
    @if ($framework->description)<p class="text-sm mt-1">{{ $framework->description }}</p>@endif
    <dl class="grid sm:grid-cols-2 gap-3 mt-3 text-sm">
        <div><dt class="text-xs text-base-content/70">Mã và phiên bản</dt><dd class="font-mono">{{ $framework->code }} · {{ $framework->version }}</dd></div>
        <div><dt class="text-xs text-base-content/70">Tổ chức</dt><dd>{{ $framework->ownerLabel() }}</dd></div>
        <div><dt class="text-xs text-base-content/70">Căn cứ ban hành</dt><dd>{{ $framework->legal_basis }}</dd></div>
        <div><dt class="text-xs text-base-content/70">Hiệu lực</dt><dd>từ {{ $framework->effective_from->format('d/m/Y') }}{{ $framework->effective_to ? ' đến ' . $framework->effective_to->format('d/m/Y') : '' }}</dd></div>
    </dl>
</div>
@include('competencyframework::competency-frameworks._filters', ['action' => route('open-frameworks.index')])
<div class="card bg-base-100 border border-base-200 p-4 sm:p-6">
    <h2 class="font-semibold text-lg mb-2">Bộ chuẩn <span class="font-normal text-sm text-base-content/70">({{ $standards->total() }})</span></h2>
    @include('competencyframework::competency-frameworks._standards')
</div>
<p class="text-xs text-base-content/70 mt-6">Lấy dữ liệu bằng máy: <code>GET {{ route('api.open-frameworks.standards', $framework->code, false) }}</code></p>
@endif
@endsection

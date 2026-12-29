@extends('layouts.backend')
@section('title', 'Khung năng lực — ' . $framework->code)

@section('content')
@php
    $user     = auth()->user();
    $editable = $framework->status->isEditable() && $user->can('update', $framework);
@endphp
<div class="flex flex-wrap items-start justify-between gap-3 mb-5">
    <div>
        <h1 class="text-2xl font-bold">{{ $framework->name }} <span class="badge badge-sm {{ $framework->status->badgeClass() }}">{{ $framework->status->label() }}</span></h1>
        <p class="text-sm text-base-content/70 font-mono">{{ $framework->code }} · {{ $framework->version }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ route('backend.competency-frameworks.export', [$framework, 'csv']) }}" class="btn btn-ghost btn-sm">Xuất CSV</a>
        <a href="{{ route('backend.competency-frameworks.export', [$framework, 'json']) }}" class="btn btn-ghost btn-sm">Xuất JSON</a>
        @can('update', $framework)
        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('new-version').showModal()">Tạo phiên bản mới</button>
        @endcan
        <a href="{{ route('backend.competency-frameworks.index') }}" class="btn btn-ghost btn-sm">Quay lại</a>
    </div>
</div>

@if (session('success'))
<div class="alert alert-success py-2 px-4 mb-4 text-sm">{{ session('success') }}</div>
@endif
@unless ($editable)
<div class="alert py-2 px-4 mb-4 text-sm">
    {{ $framework->status->isEditable() ? 'Bạn chỉ có quyền xem khung này.' : 'Khung ở trạng thái "' . $framework->status->label() . '" nên không sửa trực tiếp được. Muốn sửa hãy tạo phiên bản mới.' }}
</div>
@endunless

@include('competencyframework::competency-frameworks._review')

<div class="flex flex-wrap items-center justify-between gap-2 mt-6 mb-3">
    <h2 class="font-semibold">{{ $standards->total() }} Bộ chuẩn</h2>
    @if ($editable)
    <p class="text-sm">Thêm hoặc sửa: xuất CSV, chỉnh trong file rồi <a href="{{ route('backend.competency-frameworks.import') }}" class="link link-primary">nhập lại</a>.</p>
    @endif
</div>
@if ($groups->isNotEmpty())
@include('competencyframework::competency-frameworks._filters', ['action' => route('backend.competency-frameworks.edit', $framework)])
@endif
@if ($standards->isNotEmpty())
@include('competencyframework::competency-frameworks._scale')
@endif
@foreach ($standards as $standard)
@include('competencyframework::competency-frameworks._standard', $editable ? ['removeUrl' => route('backend.competency-frameworks.standards.destroy', [$framework, $standard['code']])] : [])
@endforeach
<div class="mt-4">{{ $standards->links() }}</div>

@can('update', $framework)
<dialog id="new-version" class="modal">
    <div class="modal-box max-w-sm">
        <h3 class="font-bold text-lg">Tạo phiên bản mới</h3>
        <p class="py-2 text-sm">Bản nháp mới có cùng danh sách Bộ chuẩn. Phiên bản này giữ nguyên.</p>
        <form method="POST" action="{{ route('backend.competency-frameworks.new-version', $framework) }}">@csrf
            <input name="version" aria-label="Số phiên bản" placeholder="VD: v1.1" maxlength="20" required class="input input-bordered input-sm w-full">
            <div class="modal-action mt-4">
                <button class="btn btn-primary btn-sm">Tạo</button>
                <button type="button" class="btn btn-ghost btn-sm" onclick="this.closest('dialog').close()">Hủy</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button>Đóng</button></form>
</dialog>
@endcan
@endsection

@extends('layouts.backend')
@section('title', 'Chưa có đồng ý')

@section('content')
<div class="card bg-base-100 border border-base-200 max-w-2xl p-6">
    <h1 class="text-xl font-bold mb-2">Không xem được dữ liệu này</h1>
    <p class="text-sm">{{ $message }}</p>
    @if ($link)<p class="mt-4"><a href="{{ $link }}" class="btn btn-primary btn-sm">Ghi phiếu đồng ý</a></p>@endif
</div>
@endsection

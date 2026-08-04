@extends('layouts.backend')
@section('title', 'Thêm vị trí')

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('backend.positions.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Position Directory</a>
    <h1 class="text-2xl font-bold text-base-content mb-5">Thêm vị trí mới</h1>

    <form method="POST" action="{{ route('backend.positions.store') }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        @include('position::_form', ['position' => null])
        <button type="submit" class="btn btn-primary btn-sm">Tạo vị trí</button>
    </form>
</div>
@endsection

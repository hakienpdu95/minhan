@extends('layouts.backend')
@section('title', 'Sửa vị trí — ' . $position->title)

@section('content')
<div class="max-w-2xl">
    <a href="{{ route('backend.positions.show', $position) }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; {{ $position->title }}</a>
    <h1 class="text-2xl font-bold text-base-content mb-5">Sửa vị trí</h1>

    <form method="POST" action="{{ route('backend.positions.update', $position) }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        @method('PUT')
        @include('position::_form', ['position' => $position])
        <button type="submit" class="btn btn-primary btn-sm">Lưu thay đổi</button>
    </form>
</div>
@endsection

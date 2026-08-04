@extends('layouts.backend')
@section('title', 'Sửa person')

@section('content')
<div class="max-w-lg">
    <a href="{{ route('backend.persons.show', $person) }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; {{ $person->legal_name }}</a>
    <h1 class="text-2xl font-bold text-base-content mb-5">Sửa hồ sơ cá nhân</h1>

    <form method="POST" action="{{ route('backend.persons.update', $person) }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf @method('PUT')
        <div class="form-control">
            <label class="label label-text text-sm">Họ tên <span class="text-error">*</span></label>
            <input type="text" name="legal_name" value="{{ old('legal_name', $person->legal_name) }}" required maxlength="255" class="input input-bordered input-sm w-full">
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Email</label>
            <input type="email" name="email" value="{{ old('email', $person->email) }}" maxlength="255" class="input input-bordered input-sm w-full">
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Điện thoại</label>
            <input type="text" name="phone" value="{{ old('phone', $person->phone) }}" maxlength="20" class="input input-bordered input-sm w-full">
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Lưu</button>
    </form>
</div>
@endsection

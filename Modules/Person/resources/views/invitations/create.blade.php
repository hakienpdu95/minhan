@extends('layouts.backend')
@section('title', 'Mời người dùng')

@section('content')
<div class="max-w-lg">
    <a href="{{ route('backend.invitations.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Invitations</a>
    <h1 class="text-2xl font-bold text-base-content mb-5">Mời người dùng vào hệ thống</h1>

    <form method="POST" action="{{ route('backend.invitations.store') }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        <div class="form-control">
            <label class="label label-text text-sm">Họ tên <span class="text-error">*</span></label>
            <input type="text" name="legal_name" value="{{ old('legal_name') }}" required maxlength="255" class="input input-bordered input-sm w-full @error('legal_name') input-error @enderror">
            @error('legal_name')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Email <span class="text-error">*</span></label>
            <input type="email" name="email" value="{{ old('email') }}" required maxlength="255" class="input input-bordered input-sm w-full @error('email') input-error @enderror">
            @error('email')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Điện thoại</label>
            <input type="text" name="phone" value="{{ old('phone') }}" maxlength="20" class="input input-bordered input-sm w-full">
        </div>
        <div class="form-control">
            <label class="label label-text text-sm">Role đề xuất</label>
            <select name="proposed_role_id" class="select select-bordered select-sm w-full">
                <option value="">— Không đề xuất —</option>
                @foreach($roles as $r)
                    <option value="{{ $r->id }}" @selected(old('proposed_role_id') == $r->id)>{{ $r->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn btn-primary btn-sm">Tạo invitation</button>
    </form>
</div>
@endsection

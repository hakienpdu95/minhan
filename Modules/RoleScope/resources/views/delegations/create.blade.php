@extends('layouts.backend')
@section('title', 'Tạo delegation')

@section('content')
<div class="max-w-lg">
    <a href="{{ route('backend.delegations.index') }}" class="link link-hover text-sm text-base-content/50 mb-3 inline-block">&larr; Delegation</a>
    <h1 class="text-2xl font-bold text-base-content mb-2">Ủy quyền tạm thời</h1>
    <p class="text-sm text-base-content/50 mb-4">Chỉ ủy quyền được các permission bạn đang có — hệ thống sẽ chặn nếu chọn ngoài danh sách này (SRS01-BR-013).</p>

    <form method="POST" action="{{ route('backend.delegations.store') }}" class="bg-base-100 border border-base-200 rounded-xl p-5 space-y-4">
        @csrf
        <div class="form-control">
            <label class="label label-text text-sm">Người nhận ủy quyền (user_id) <span class="text-error">*</span></label>
            <input type="number" name="delegatee_id" required class="input input-bordered input-sm w-full @error('delegatee_id') input-error @enderror">
            @error('delegatee_id')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>

        <div class="form-control">
            <label class="label label-text text-sm">Permission ủy quyền <span class="text-error">*</span></label>
            <div class="max-h-48 overflow-y-auto border border-base-200 rounded-lg p-2 space-y-1">
                @forelse($myPermissions as $perm)
                    <label class="flex items-center gap-2 text-sm py-0.5">
                        <input type="checkbox" name="permission_names[]" value="{{ $perm }}" class="checkbox checkbox-xs">
                        {{ $perm }}
                    </label>
                @empty
                    <p class="text-sm text-base-content/40">Bạn chưa có permission nào để ủy quyền.</p>
                @endforelse
            </div>
            @error('permission_names')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>

        <div class="form-control">
            <label class="label label-text text-sm">Lý do <span class="text-error">*</span></label>
            <textarea name="reason" rows="2" required class="textarea textarea-bordered textarea-sm w-full @error('reason') textarea-error @enderror"></textarea>
            @error('reason')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
        </div>

        <div class="grid grid-cols-2 gap-4">
            <div class="form-control">
                <label class="label label-text text-sm">Từ <span class="text-error">*</span></label>
                <input type="datetime-local" name="start_at" required class="input input-bordered input-sm w-full @error('start_at') input-error @enderror">
                @error('start_at')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
            </div>
            <div class="form-control">
                <label class="label label-text text-sm">Đến <span class="text-error">*</span></label>
                <input type="datetime-local" name="end_at" required class="input input-bordered input-sm w-full @error('end_at') input-error @enderror">
                @error('end_at')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-sm">Tạo delegation</button>
    </form>
</div>
@endsection

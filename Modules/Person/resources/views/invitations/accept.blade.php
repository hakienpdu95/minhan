@extends('layouts.auth')
@section('title', 'Kích hoạt tài khoản')

@section('content')
<div class="w-full max-w-md">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">
            <h1 class="text-xl font-bold text-center">Kích hoạt tài khoản</h1>
            <p class="text-sm text-base-content/60 text-center">{{ $invitation->email }}</p>

            @if($invitation->status->value !== 'pending' || $invitation->expires_at->isPast())
                <div class="alert alert-error text-sm">Invitation này đã hết hạn, đã dùng hoặc đã bị thu hồi.</div>
            @else
                <form method="POST" action="{{ route('invitations.accept.store', $token) }}" class="space-y-4">
                    @csrf
                    <div class="form-control">
                        <label class="label label-text text-sm">Họ tên</label>
                        <input type="text" name="name" required maxlength="255" class="input input-bordered w-full @error('name') input-error @enderror">
                        @error('name')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-control">
                        <label class="label label-text text-sm">Mật khẩu</label>
                        <input type="password" name="password" required minlength="8" class="input input-bordered w-full @error('password') input-error @enderror">
                        @error('password')<span class="text-error text-xs mt-1">{{ $message }}</span>@enderror
                    </div>
                    <div class="form-control">
                        <label class="label label-text text-sm">Xác nhận mật khẩu</label>
                        <input type="password" name="password_confirmation" required minlength="8" class="input input-bordered w-full">
                    </div>
                    <button type="submit" class="btn btn-primary w-full">Kích hoạt</button>
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

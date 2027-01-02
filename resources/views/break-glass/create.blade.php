@extends('layouts.auth')

@section('title', 'Nêu lý do xem dữ liệu cá nhân')

@section('content')
<div class="w-full max-w-md">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">

            <div class="text-center">
                <h1 class="text-xl font-bold ">Nêu lý do để xem dữ liệu cá nhân</h1>
                <p class="text-base-content/60 text-sm mt-1">
                    Trang này có thông tin của từng người lao động (minh chứng, hồ sơ, kết quả đánh giá). Tài khoản quản trị chỉ xem được
                    trong 30 phút sau khi nêu lý do. Lý do và các trang đã mở được ghi vào nhật ký.
                </p>
            </div>

            @if ($errors->any())
                <div class="alert alert-error text-sm">
                    <ul class="list-disc list-inside space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form method="POST" action="{{ route('break-glass.store') }}" class="flex flex-col gap-3">
                @csrf
                <label class="form-control w-full">
                    <div class="label pb-1">
                        <span class="label-text font-medium">Lý do</span>
                    </div>
                    <textarea name="reason" rows="3" required minlength="10" maxlength="255"
                              class="textarea textarea-bordered w-full">{{ old('reason') }}</textarea>
                </label>

                <button type="submit" class="btn btn-primary w-full">Xác nhận và tiếp tục</button>
            </form>

        </div>
    </div>
</div>
@endsection

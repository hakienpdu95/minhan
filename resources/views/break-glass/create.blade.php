@extends('layouts.auth')

@section('title', 'Yêu cầu quyền khẩn cấp')

@section('content')
<div class="w-full max-w-md">
    <div class="card bg-base-100 shadow-xl">
        <div class="card-body gap-4">

            <div class="text-center">
                <h1 class="text-xl font-bold text-error">Yêu cầu quyền khẩn cấp (Break-glass)</h1>
                <p class="text-base-content/60 text-sm mt-1">
                    Tài khoản của bạn không mặc nhiên xem được dữ liệu chuyên môn nhạy cảm (minh chứng, hồ sơ năng lực cá nhân).
                    Nhập lý do khẩn cấp để được cấp quyền tạm thời trong 30 phút — hành động này sẽ được ghi log.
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
                        <span class="label-text font-medium">Lý do khẩn cấp</span>
                    </div>
                    <textarea name="reason" rows="3" required minlength="10" maxlength="255"
                              class="textarea textarea-bordered w-full">{{ old('reason') }}</textarea>
                </label>

                <button type="submit" class="btn btn-error w-full">Xác nhận và tiếp tục</button>
            </form>

        </div>
    </div>
</div>
@endsection

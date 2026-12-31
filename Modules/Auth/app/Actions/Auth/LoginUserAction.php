<?php

namespace Modules\Auth\Actions\Auth;

use App\Models\User;
use App\Support\DefaultPassword;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;

class LoginUserAction
{
    use AsAction;

    /**
     * Xác thực credentials và trả về User nếu hợp lệ, null nếu thất bại.
     * Được gọi bởi Fortify::authenticateUsing() — Fortify tự xử lý remember-me
     * và session sau khi callback trả về user.
     */
    public function handle(Request $request): ?Authenticatable
    {
        /** @var User|null $user */
        $user = User::where('email', Str::lower($request->string('email')))->first();

        // Sai email hoặc sai mật khẩu → trả null để Fortify xử lý
        // (tăng rate limiter + dùng trans('auth.failed'))
        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            return null;
        }

        if (! $user->canLogin()) {
            throw ValidationException::withMessages([
                'email' => 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.',
            ]);
        }

        // Chỉ biết mật khẩu gốc ở đây, nên đây là chỗ duy nhất chặn được mật khẩu mặc định của CSDL chép từ máy phát triển.
        if (app()->isProduction() && DefaultPassword::matches((string) $request->string('password'))) {
            throw ValidationException::withMessages([
                'email' => 'Tài khoản còn dùng mật khẩu mặc định nên không đăng nhập được. Hãy đặt mật khẩu mới bằng "Quên mật khẩu" hoặc nhờ quản trị máy chủ.',
            ]);
        }

        return $user;
    }
}

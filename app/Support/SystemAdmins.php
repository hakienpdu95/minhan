<?php

namespace App\Support;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\ActivityLog\Core\ActivityLogger;

/** Tạo tài khoản super-admin hoặc đặt lại mật khẩu cho nó. Mật khẩu do người cài đặt đưa vào, không có giá trị mặc định. */
final class SystemAdmins
{
    public const ROLE = 'super-admin';

    /** @return bool true = tạo mới, false = đặt lại mật khẩu */
    public static function save(string $email, string $password, ?string $name = null): bool
    {
        $email  = mb_strtolower(trim($email));
        $errors = Validator::make(compact('email', 'password'), ['email' => ['required', 'email', 'max:255'], 'password' => ['required', Password::min(12)->mixedCase()->numbers()]],
            ['email.*' => 'Email không hợp lệ.', 'password.*' => 'Mật khẩu phải có ít nhất 12 ký tự, gồm chữ hoa, chữ thường và chữ số.'])->errors();
        if ($errors->isNotEmpty()) {
            throw new DomainException($errors->first());
        }

        return DB::transaction(function () use ($email, $password, $name) {
            $user = User::withoutGlobalScopes()->where('email', $email)->lockForUpdate()->first();
            // Không biến một tài khoản đang dùng thành super-admin chỉ vì gõ nhầm email.
            if ($user && ! $user->hasRole(self::ROLE)) {
                throw new DomainException('Email này thuộc một tài khoản khác không phải super-admin.');
            }
            $isNew = $user === null;
            $user ??= new User();
            $user->forceFill([
                'name' => $name ?? $user->name ?? 'Quản trị hệ thống', 'email' => $email, 'password' => $password, 'remember_token' => null,
                'email_verified_at' => $user->email_verified_at ?? now(), 'trust_level' => max((int) $user->trust_level, 2),
            ])->save();
            $isNew && $user->assignRole(self::ROLE);
            config('session.driver') === 'database' && DB::table(config('session.table'))->where('user_id', $user->id)->delete();
            ActivityLogger::record('User', $isNew ? 'system_admin.created' : 'system_admin.password_reset', $user);

            return $isNew;
        });
    }
}

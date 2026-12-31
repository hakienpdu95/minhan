<?php

namespace App\Console\Commands;

use App\Support\SystemAdmins;
use DomainException;
use Illuminate\Console\Command;

class SaveSystemAdmin extends Command
{
    protected $signature = 'user:create-admin {email : Email đăng nhập} {--name= : Tên hiển thị}';

    protected $description = 'Tạo tài khoản super-admin, hoặc đặt lại mật khẩu cho super-admin đã có; mật khẩu gõ trực tiếp, không hiện ra màn hình';

    public function handle(): int
    {
        $password = (string) $this->secret('Mật khẩu mới (ít nhất 12 ký tự, có chữ hoa, chữ thường, chữ số)');
        if ($password !== (string) $this->secret('Gõ lại mật khẩu')) {
            $this->error('Hai lần gõ không giống nhau.');

            return self::FAILURE;
        }

        try {
            $created = SystemAdmins::save($this->argument('email'), $password, $this->option('name'));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info($created ? 'Đã tạo tài khoản super-admin.' : 'Đã đặt mật khẩu mới.');
        // Phiên lưu ngoài CSDL thì không tìm theo người dùng được.
        $created || config('session.driver') === 'database' || $this->warn('Phiên đang đăng nhập chưa bị thoát. Cần thoát ngay thì xóa kho phiên (mọi người phải đăng nhập lại).');

        return self::SUCCESS;
    }
}

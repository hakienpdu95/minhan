<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\DefaultPassword;
use App\Support\DemoData;
use App\Support\SystemAdmins;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Actions\Auth\LoginUserAction;
use Modules\Auth\Database\Seeders\AuthDatabaseSeeder;
use Tests\TestCase;

/** Không còn mật khẩu ghi sẵn cho super-admin, và production từ chối mật khẩu mặc định cùng mọi tài khoản mẫu. */
class SystemAdminAccountTest extends TestCase
{
    use DatabaseTransactions;

    private const STRONG = 'Mat-khau-Rieng-2027';

    private function login(string $email, string $password): ?User
    {
        return LoginUserAction::run(Request::create('/login', 'POST', compact('email', 'password')));
    }

    private function refused(string $email, string $password, string $message): void
    {
        try {
            $this->login($email, $password);
            $this->fail("{$email} vẫn đăng nhập được");
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
    }

    private function removeAdmins(): void
    {
        DB::table('model_has_roles')->where('role_id', DB::table('roles')->where('name', SystemAdmins::ROLE)->value('id'))->delete();
    }

    private function seedAccounts(?string $email = null, ?string $password = null): void
    {
        config(['auth.first_admin' => compact('email', 'password')]);
        app(AuthDatabaseSeeder::class)->run();
    }

    public function test_production_refuses_a_super_admin_with_the_old_default_password(): void
    {
        // Đọc lại từ danh sách băm: test cũng không ghi mật khẩu cũ ra.
        $this->assertTrue(DefaultPassword::matches('password'));
        $admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        $admin->forceFill(['password' => Hash::make('password')])->save();
        $this->assertSame($admin->id, $this->login($admin->email, 'password')?->id); // máy phát triển vẫn dùng được

        $this->app->detectEnvironment(fn () => 'production');
        $this->refused($admin->email, 'password', 'mật khẩu mặc định');
        $this->assertNull($this->login($admin->email, 'sai-mat-khau'));

        SystemAdmins::save($admin->email, self::STRONG);
        $this->assertSame($admin->id, $this->login($admin->email, self::STRONG)?->id);
    }

    public function test_production_refuses_the_four_older_test_accounts_and_the_command_locks_them(): void
    {
        $emails = ['nguyenvana@agroviet.test', 'tranthib@agroviet.test', 'levanc@agroviet.test', 'nhanvien_test@thuchocvn.com'];
        foreach ($emails as $email) {
            User::withoutGlobalScopes()->where('email', $email)->first()?->forceFill(['password' => Hash::make(self::STRONG)])->save()
                ?? User::create(['name' => 'T', 'email' => $email, 'password' => Hash::make(self::STRONG), 'email_verified_at' => now()]);
        }
        $open = fn () => User::withoutGlobalScopes()->whereIn('email', $emails)->get()->filter->canLogin()->count();
        $this->assertSame(4, $open());

        $this->app->detectEnvironment(fn () => 'production');
        foreach ($emails as $email) {
            $this->refused($email, self::STRONG, 'khóa');
        }
        $this->app->detectEnvironment(fn () => 'testing');

        $this->artisan('accounts:lock-demo --force')->assertSuccessful();
        $this->assertSame(4, $open()); // không có --all thì chỉ khóa 10 tài khoản theo vai trò
        $this->artisan('accounts:lock-demo --all --force')->assertSuccessful();
        $this->assertSame([0, 0], [$open(), DemoData::accounts()->get()->filter->canLogin()->count()]);
        $this->artisan('accounts:lock-demo --all --unlock --force')->assertSuccessful();
        $this->assertSame(4, $open());
    }

    public function test_a_new_installation_has_no_account_until_someone_supplies_a_password(): void
    {
        $count = fn () => User::withoutGlobalScopes()->role(SystemAdmins::ROLE)->count();
        $this->removeAdmins();
        $this->seedAccounts();
        $this->assertSame(0, $count());

        foreach (['password', 'Ngan-1', 'khongcochuhoa2027'] as $weak) {
            $this->assertThrows(fn () => $this->seedAccounts('quan-tri@example.org', $weak), DomainException::class);
        }
        $this->assertSame(0, $count());

        $this->seedAccounts('Quan-Tri@example.org', self::STRONG);
        $admin = User::withoutGlobalScopes()->role(SystemAdmins::ROLE)->sole();
        $this->assertSame(['quan-tri@example.org', null], [$admin->email, $admin->organization_id]);
        $this->assertTrue(Hash::check(self::STRONG, $admin->password));

        // Chạy lại seeder không đổi mật khẩu của người đang dùng.
        $this->seedAccounts('khac@example.org', 'Mat-khau-Khac-2028');
        $this->assertSame([1, $admin->password], [$count(), $admin->fresh()->password]);
    }

    public function test_command_creates_then_resets_but_never_promotes_another_account(): void
    {
        $run = fn (string $email, string $first, string $second) => $this->artisan('user:create-admin', ['email' => $email])
            ->expectsQuestion('Mật khẩu mới (ít nhất 12 ký tự, có chữ hoa, chữ thường, chữ số)', $first)->expectsQuestion('Gõ lại mật khẩu', $second);
        $run('moi@example.org', self::STRONG, 'khac')->assertFailed();
        $run('moi@example.org', self::STRONG, self::STRONG)->assertSuccessful();
        $admin = User::withoutGlobalScopes()->where('email', 'moi@example.org')->sole();
        $this->assertTrue($admin->hasRole(SystemAdmins::ROLE));
        $this->assertDatabaseHas('activity_log', ['action' => 'system_admin.created', 'subject_id' => $admin->id]);

        $run('moi@example.org', 'Mat-khau-Khac-2028', 'Mat-khau-Khac-2028')->assertSuccessful();
        $this->assertTrue(Hash::check('Mat-khau-Khac-2028', $admin->fresh()->password));
        $this->assertDatabaseHas('activity_log', ['action' => 'system_admin.password_reset', 'subject_id' => $admin->id]);

        $other = User::where('email', 'regulator@demo.test')->firstOrFail();
        $run($other->email, self::STRONG, self::STRONG)->assertFailed();
        $this->assertSame([false, $other->password], [$other->fresh()->hasRole(SystemAdmins::ROLE), $other->fresh()->password]);
    }
}

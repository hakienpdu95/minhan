<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use App\Support\DemoData;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Modules\Auth\Actions\Auth\LoginUserAction;
use Modules\CompetencyFramework\Database\Seeders\CompetencyFrameworkDemoSeeder;
use Modules\Evidence\Database\Seeders\EVMWorkflowDemoSeeder;
use Modules\Twin\Database\Seeders\DigitalTwinAgricultureSeeder;
use RuntimeException;
use Tests\TestCase;

/** Tài khoản mẫu không vào được production; tài khoản khóa hoặc chưa bật MFA không lách qua API được. */
class DemoAccountsAndMfaTest extends TestCase
{
    use DatabaseTransactions;

    /** Trình duyệt gọi API bằng phiên đăng nhập của web: Sanctum nhận ra qua Referer. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeader('Referer', 'http://' . config('sanctum.stateful')[0]);
    }

    private function account(string $name, bool $mfa = true): User
    {
        $user = User::where('email', $name . DemoData::DOMAIN)->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => $mfa ? now() : null])->save();
        TenantContext::flush();
        // Mỗi tài khoản một phiên mới: Sanctum đối chiếu phiên với người đang đăng nhập.
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $user->fresh();
    }

    private function production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
    }

    public function test_demo_accounts_cannot_log_in_on_production(): void
    {
        $login = fn (string $email) => $this->post('/login', ['email' => $email, 'password' => 'mat-khau-thu']);
        $user  = $this->account('org_manager');
        $user->forceFill(['password' => Hash::make('mat-khau-thu')])->save();
        $login($user->email);
        $this->assertAuthenticatedAs($user);
        auth()->guard('web')->logout();

        $this->production();
        // Gọi thẳng bước xác thực: trên production trang đăng nhập còn đòi xác minh chống bot.
        $check = fn (string $email) => LoginUserAction::run(Request::create('/login', 'POST', ['email' => $email, 'password' => 'mat-khau-thu']));
        $this->assertThrows(fn () => $check('ORG_MANAGER' . DemoData::DOMAIN), ValidationException::class);
        // Tài khoản "mau-*" của sample:core-twin cùng tên miền nên cùng bị chặn.
        User::create(['name' => 'Mẫu', 'email' => 'mau-t99' . DemoData::DOMAIN, 'password' => Hash::make('mat-khau-thu'), 'organization_id' => $user->organization_id, 'email_verified_at' => now()]);
        $this->assertThrows(fn () => $check('mau-t99' . DemoData::DOMAIN), ValidationException::class);
        // Phiên còn từ trước khi đổi môi trường cũng bị đẩy ra, cả ở API.
        $this->actingAs($user)->get(route('backend.dashboard'))->assertRedirect(route('login'));
        $this->actingAs($user)->getJson('/api/notifications/unread-count')->assertForbidden();

        $real = User::create(['name' => 'Người thật', 'email' => 'nguoi@example.org', 'password' => Hash::make('mat-khau-thu'), 'organization_id' => $user->organization_id, 'email_verified_at' => now()]);
        $this->assertSame($real->id, $check('nguoi@example.org')?->id);
    }

    public function test_sample_seeders_refuse_production(): void
    {
        $this->production();
        $count = [User::count(), DB::table('organizations')->count()];
        foreach ([DigitalTwinAgricultureSeeder::class, EVMWorkflowDemoSeeder::class, CompetencyFrameworkDemoSeeder::class, UserSeeder::class, DemoDataSeeder::class] as $seeder) {
            try {
                app($seeder)->run();
                $this->fail($seeder);
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('production', $e->getMessage(), $seeder);
            }
        }
        $this->assertSame($count, [User::count(), DB::table('organizations')->count()]);
    }

    public function test_lock_command_locks_the_ten_accounts_and_can_reopen_them(): void
    {
        $emails = array_map(fn ($name) => $name . DemoData::DOMAIN, DemoData::ACCOUNTS);
        $open   = fn () => User::whereIn('email', $emails)->get()->filter->canLogin()->count();
        $others = fn () => User::whereNotIn('email', $emails)->where('status', 'active')->count();
        $kept   = $others();
        $this->assertSame(10, $open());
        config(['session.driver' => 'database']);
        $id = User::where('email', $emails[0])->value('id');
        DB::table('sessions')->insert(['id' => 'phien-thu', 'user_id' => $id, 'payload' => '', 'last_activity' => time()]);

        $this->artisan('accounts:lock-demo')->expectsConfirmation('Đổi 10 tài khoản trên CSDL ' . DB::getDatabaseName() . ' thành "Tạm khóa"?', 'no')->assertSuccessful();
        $this->assertSame(10, $open());
        $this->artisan('accounts:lock-demo --force')->assertSuccessful();
        $this->assertSame([0, $kept, 0], [$open(), $others(), DB::table('sessions')->where('user_id', $id)->count()]);
        $this->assertDatabaseHas('activity_log', ['action' => 'demo_account.locked', 'subject_id' => $id]);
        $this->artisan('accounts:lock-demo --unlock --force')->assertSuccessful();
        $this->assertSame([10, $kept], [$open(), $others()]);
    }

    public function test_api_refuses_accounts_that_must_use_mfa_but_have_not(): void
    {
        $paths = [['get', '/api/notifications'], ['get', '/api/notifications/unread-count'], ['post', '/api/notifications/read-all']];
        foreach (['admin', 'business_admin'] as $name) {
            $this->actingAs($this->account($name, mfa: false));
            foreach ($paths as [$method, $path]) {
                $this->json($method, $path)->assertForbidden()->assertJsonPath('message', fn ($m) => str_contains($m, 'MFA'));
                $this->{$method}($path)->assertForbidden(); // không khai Accept: json cũng không được chuyển hướng
            }
            $this->getJson(route('backend.api.users'))->assertForbidden(); // API nội bộ nằm ở nhóm web
            $this->get(route('backend.dashboard'))->assertRedirect(route('auth.profile'));
            $this->get(route('auth.profile'))->assertOk();
            $this->actingAs($this->account($name))->getJson('/api/notifications/unread-count')->assertOk();
        }
        // Vai trò không buộc MFA thì vẫn dùng được; tài khoản bị khóa thì không.
        $user = $this->account('individual', mfa: false);
        $this->actingAs($user)->getJson('/api/notifications/unread-count')->assertOk();
        $user->forceFill(['status' => 'suspended'])->save();
        $this->actingAs($user->fresh())->getJson('/api/notifications/unread-count')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/notifications/unread-count')->assertUnauthorized();
        $this->getJson('/api/v1/open-frameworks')->assertOk(); // tra cứu công khai không bị ảnh hưởng
    }
}

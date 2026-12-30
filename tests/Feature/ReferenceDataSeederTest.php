<?php

namespace Tests\Feature;

use App\Support\SensitiveDataAccess;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Organization\Database\Seeders\OrganizationRolePermissionSeeder;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class ReferenceDataSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_reference_seed_repairs_drift_and_is_idempotent(): void
    {
        $this->artisan('db:seed', ['--class' => 'ReferenceDataSeeder', '--force' => true])->assertSuccessful();
        $count = DB::table('data_sources')->count();

        DB::table('indicators')->where('code', 'HPI01')->update(['name' => 'Sai']);
        DB::table('data_sources')->where('code', 'KHAO-SAT')->delete();
        $this->artisan('reference:check')->expectsOutputToContain('HPI01')->assertFailed();

        $this->artisan('db:seed', ['--class' => 'ReferenceDataSeeder', '--force' => true])->assertSuccessful();
        $this->artisan('reference:check')->assertSuccessful();
        $this->assertSame($count, DB::table('data_sources')->count());
    }

    public function test_template_roles_never_receive_labor_permissions(): void
    {
        $this->seed(OrganizationRolePermissionSeeder::class);

        $this->assertSame(0, DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_id')->join('permissions', 'permissions.id', '=', 'permission_id')
            ->whereIn('roles.name', ['owner', 'admin', 'manager', 'member'])
            ->whereIn('permissions.name', SensitiveDataAccess::EXPLICIT_GRANT_ONLY)->count());
    }

    public function test_demo_seed_refuses_production(): void
    {
        $this->app['env'] = 'production';
        $this->expectExceptionMessage('production');
        (new DemoDataSeeder)->run();
    }
}

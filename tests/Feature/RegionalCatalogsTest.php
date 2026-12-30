<?php

namespace Tests\Feature;

use App\Models\AcademicMajor;
use App\Models\AreaClassification;
use App\Models\IndustrialZone;
use App\Models\PriorityGroup;
use App\Models\User;
use App\Models\Ward;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Organization\Models\Organization;
use Modules\RoleProfile\Models\JobPosition;
use Tests\TestCase;

/** Chạy trên DB dev đã nạp danh mục; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class RegionalCatalogsTest extends TestCase
{
    use DatabaseTransactions;

    private array $dirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (AreaClassification::count() === 0 || AcademicMajor::where('education_level', 'college')->doesntExist()) {
            $this->markTestSkipped('Chưa chạy import:academic-majors / import:regional-catalogs.');
        }

        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail());
    }

    protected function tearDown(): void
    {
        foreach ($this->dirs as $dir) {
            array_map('unlink', glob($dir . '/*'));
            rmdir($dir);
        }
        parent::tearDown();
    }

    private function import(array $files)
    {
        $this->dirs[] = $dir = sys_get_temp_dir() . '/catalogs-' . uniqid();
        mkdir($dir);
        foreach ($files as $name => $rows) {
            file_put_contents("{$dir}/{$name}.json", json_encode($rows));
        }

        return $this->artisan('import:regional-catalogs', ['--path' => $dir]);
    }

    private function zone(array $overrides = []): array
    {
        return [
            'code' => 'TEST-KCN', 'name' => 'KCN kiểm thử', 'zone_type' => 'industrial_park', 'province_code' => '25',
            'legal_basis' => 'Văn bản kiểm thử', 'ward_codes' => [$this->ward('25')], ...$overrides,
        ];
    }

    private function ward(string $province): string
    {
        return Ward::where('province_code', $province)->value('ward_code');
    }

    public function test_phu_tho_area_classification_matches_the_published_totals(): void
    {
        $count = fn (string $type, string $value, string $date) => AreaClassification::where(compact('type', 'value'))
            ->whereHas('ward', fn ($q) => $q->where('province_code', '25'))->effectiveOn(Carbon::parse($date))->count();

        $this->assertSame([9, 11, 52, 29], [
            $count('ethnic_zone', 'I', '2027-06-30'), $count('ethnic_zone', 'II', '2027-06-30'),
            $count('ethnic_zone', 'III', '2027-06-30'), $count('mountainous', 'yes', '2027-06-30'),
        ]);
        $this->assertSame(0, $count('ethnic_zone', 'III', '2025-12-31'));
        $this->assertSame(0, $count('ethnic_zone', 'III', '2031-01-01'));
    }

    public function test_area_import_rejects_wrong_province_and_overlapping_periods(): void
    {
        $row = ['type' => 'ethnic_zone', 'value' => 'I', 'province_code' => '25', 'legal_basis' => 'x',
            'effective_from' => '2031-01-01', 'ward_codes' => [$this->ward('25')]];
        $before = AreaClassification::count();

        $this->import(['area_classifications' => [[...$row, 'ward_codes' => [$this->ward('38')]]]])->assertFailed()->run();
        $this->import(['area_classifications' => [$row, [...$row, 'value' => 'II', 'effective_from' => '2032-01-01']]])->assertFailed()->run();
        $this->import(['area_classifications' => [[...$row, 'value' => 'IV']]])->assertFailed()->run();

        $this->assertSame($before, AreaClassification::count());
    }

    public function test_industrial_zone_can_be_imported_and_assigned_only_within_its_province(): void
    {
        $this->import(['industrial_zones' => [$this->zone(['ward_codes' => [$this->ward('38')]])]])->assertFailed()->run();
        $this->import(['industrial_zones' => [$this->zone()]])->assertSuccessful()->run();
        $this->import(['industrial_zones' => [$this->zone()]])->assertSuccessful()->run();

        $zone = IndustrialZone::where('code', 'TEST-KCN')->firstOrFail();
        $this->assertSame(1, $zone->wards()->count());

        $payload = [
            'name' => 'Tổ chức trong KCN', 'status' => 'active', 'org_type' => 'enterprise', 'tax_code' => '0000000027',
            'province_code' => '25', 'ward_code' => $this->ward('25'), 'industrial_zone_id' => $zone->id,
        ];
        $url = route('backend.organizations.store');

        $this->post($url, [...$payload, 'province_code' => '38', 'ward_code' => $this->ward('38')])
            ->assertSessionHasErrors('industrial_zone_id');
        $this->post($url, $payload)->assertSessionHasNoErrors();

        $organization = Organization::withoutTenant()->where('tax_code', '0000000027')->firstOrFail();
        $this->get(route('backend.organizations.show', $organization))->assertOk()->assertSee('KCN kiểm thử');
        $this->get(route('backend.organizations.edit', $organization))->assertOk()->assertSee('ts-industrial_zone_id');
        $this->get(route('backend.organizations.create'))->assertOk()->assertSee('KCN kiểm thử');
    }

    public function test_priority_groups_link_to_all_three_catalogs(): void
    {
        $this->assertSame(6, PriorityGroup::count());
        $this->assertEquals(100, PriorityGroup::sum('investment_share'));

        $row = ['code' => 'LOGISTICS', 'name' => 'Logistics', 'priority_level' => 'very_high', 'legal_basis' => 'x', 'effective_from' => '2026-08-29'];

        $this->import(['priority_groups' => [[...$row, 'industry_sector_codes' => ['99999']]]])->assertFailed()->run();
        $this->import(['priority_groups' => [[...$row, 'industry_sector_codes' => ['4933'], 'job_category_codes' => ['2152'],
            'academic_majors' => [['education_level' => 'college', 'code' => '140201']]]]])->assertSuccessful()->run();

        $group = PriorityGroup::where('code', 'LOGISTICS')->firstOrFail();
        $this->assertSame([1, 1, 1], [$group->industrySectors()->count(), $group->jobCategories()->count(), $group->academicMajors()->count()]);

        // File không khai báo liên kết thì không được xóa liên kết đang có.
        $this->import(['priority_groups' => [$row]])->assertSuccessful()->run();
        $this->assertSame(1, $group->industrySectors()->count());
    }

    public function test_academic_major_tree_keeps_every_level_separate(): void
    {
        $tree  = $this->getJson(route('backend.api.academic-majors'))->assertOk()->json('data');
        $nodes = 0;
        $walk  = function (array $list, ?string $level) use (&$walk, &$nodes) {
            foreach ($list as $node) {
                $nodes++;
                $this->assertSame($level ?? $node['education_level'], $node['education_level']);
                $walk($node['_children'] ?? [], $node['education_level']);
            }
        };
        $walk($tree, null);

        $this->assertSame(AcademicMajor::count(), $nodes);
        $this->assertSame([1], array_values(array_unique(array_column($tree, 'level'))));
        $this->get(route('backend.academic-majors.index'))->assertOk()->assertSee('Trung học nghề');
    }

    public function test_broad_positions_are_hidden_from_role_profile_and_user_forms(): void
    {
        $broad = JobPosition::whereHas('jobCategory', fn ($q) => $q->where('level_depth', '<', 4))->firstOrFail();
        $fine  = JobPosition::whereNull('organization_id')->assignable()->firstOrFail();

        foreach (['backend.api.job-positions.tree', 'backend.users.create'] as $route) {
            $this->get(route($route))->assertOk()->assertSee($fine->id)->assertDontSee($broad->id);
        }
    }
}

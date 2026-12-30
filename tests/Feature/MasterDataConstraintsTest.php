<?php

namespace Tests\Feature;

use App\Models\IndustrySector;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Organization\Models\Organization;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Tests\TestCase;

/**
 * Cần DB đã seed và đã nạp danh mục (import:*). phpunit.xml trỏ vào DB dev,
 * nên chỉ dùng transaction rollback — KHÔNG dùng RefreshDatabase ở đây.
 */
class MasterDataConstraintsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (Ward::count() === 0 || IndustrySector::count() === 0) {
            $this->markTestSkipped('Chưa nạp danh mục địa bàn / ngành kinh tế.');
        }

        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail());
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name'               => 'Tổ chức kiểm thử ràng buộc',
            'status'             => 'active',
            'org_type'           => 'enterprise',
            'tax_code'           => '0000000019',
            'province_code'      => '25',
            'ward_code'          => Ward::where('province_code', '25')->value('ward_code'),
            'industry_sector_id' => IndustrySector::where('code', '2620')->value('id'),
            ...$overrides,
        ];
    }

    private function storeOrganization(array $overrides = [])
    {
        return $this->post(route('backend.organizations.store'), $this->payload($overrides));
    }

    public function test_valid_organization_is_created_and_displayed_with_its_sector(): void
    {
        $this->storeOrganization()->assertSessionHasNoErrors();
        $organization = Organization::withoutTenant()->where('tax_code', '0000000019')->firstOrFail();

        $this->assertSame('2620', $organization->industrySector->code);
        $this->get(route('backend.organizations.show', $organization))->assertOk()->assertSee('2620');
        $this->get(route('backend.organizations.edit', $organization))->assertOk()->assertSee('ts-industry_sector_id');
        $this->get(route('backend.organizations.create'))->assertOk()->assertSee('ts-industry_sector_id');

        // Lưu lại chính nó không được báo trùng MST.
        $this->put(route('backend.organizations.update', $organization), $this->payload(['name' => 'Tên mới']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Tên mới', $organization->fresh()->name);
    }

    public function test_tax_code_format_and_uniqueness(): void
    {
        foreach (['123', '0123456789001', '0123456789-01', 'ABCDEFGHIJ', "0000000019\n1"] as $bad) {
            $this->storeOrganization(['tax_code' => $bad])->assertSessionHasErrors('tax_code');
        }

        $this->storeOrganization()->assertSessionHasNoErrors();
        $this->storeOrganization()->assertSessionHasErrors('tax_code');
        $this->storeOrganization(['tax_code' => '0000000019-001'])->assertSessionHasNoErrors();
    }

    public function test_ward_must_belong_to_selected_province(): void
    {
        $wardOfThanhHoa = Ward::where('province_code', '38')->value('ward_code');

        $this->storeOrganization(['ward_code' => $wardOfThanhHoa])->assertSessionHasErrors('ward_code');
    }

    public function test_industry_sector_must_be_level_four_or_five(): void
    {
        $this->storeOrganization(['industry_sector_id' => IndustrySector::where('code', '26')->value('id')])
            ->assertSessionHasErrors('industry_sector_id');
        $this->storeOrganization(['industry_sector_id' => null])->assertSessionHasNoErrors();
    }

    public function test_job_position_requires_detailed_occupation(): void
    {
        $payload = ['name' => 'Vị trí kiểm thử', 'code' => 'TEST-RB-01', 'sector_type' => 'common', 'status' => 'active'];

        $this->post(route('backend.job-positions.store'), [...$payload, 'job_category_code' => '215'])
            ->assertSessionHasErrors('job_category_code');

        $this->post(route('backend.job-positions.store'), [...$payload, 'job_category_code' => '2152'])
            ->assertSessionHasNoErrors();

        $position = JobPosition::where('code', 'TEST-RB-01')->firstOrFail();
        $this->assertSame('2152', $position->jobCategory->code);

        $this->put(route('backend.job-positions.update', $position), [...$payload, 'job_category_code' => '21'])
            ->assertSessionHasErrors('job_category_code');
        $this->put(route('backend.job-positions.update', $position), [...$payload, 'job_category_code' => '21520'])
            ->assertSessionHasNoErrors();
    }

    public function test_suggestions_exclude_broad_occupation_groups(): void
    {
        $json  = $this->getJson(route('backend.api.job-positions.suggestions'))->assertOk()->json();
        $codes = array_column($json['data'], 'job_category_code');

        $this->assertNotEmpty($codes);
        $this->assertSame([], array_filter($codes, fn ($code) => $code !== null && strlen($code) < 4));

        // Đủ mọi nghề cấp 4, và lần theo nhóm cha nào cũng tới nhóm cấp 1.
        $this->assertSame([], array_diff(JobCategory::where('level_depth', 4)->pluck('code')->all(), $codes));
        $parents = array_column([...$json['groups'], ...$json['data']], 'parent', 'id');
        $this->assertCount(count($json['groups']) + count($json['data']), $parents);
        $roots   = JobCategory::where('level_depth', 1)->pluck('id')->all();
        foreach ($json['data'] as $row) {
            if ($row['job_category_code'] !== null) {
                for ($id = $row['parent']; ($parents[$id] ?? null) !== null; $id = $parents[$id]);
                $this->assertContains($id, $roots, $row['name']);
            }
        }
    }

    public function test_organization_list_can_sort_by_sector(): void
    {
        $this->storeOrganization()->assertSessionHasNoErrors();

        $this->getJson('/backend/api/organizations?sort[0][field]=industry&sort[0][dir]=desc')
            ->assertOk()->assertJsonFragment(['tax_code' => '0000000019']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\TestCase;

/** Trang vị trí cho biết vị trí làm gì và còn thiếu gì; đang dùng thì không xóa được. */
class JobPositionPageTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $organization;

    private JobPosition $position;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
        $this->organization = Organization::create(['name' => 'Tổ chức thử', 'status' => 'active']);
        $this->position     = $this->position('T-01');
    }

    private function position(string $code): JobPosition
    {
        return JobPosition::create(['organization_id' => $this->organization->id, 'name' => "Vị trí {$code}", 'code' => $code, 'sector_type' => 'common', 'status' => 'active']);
    }

    private function profile(RoleProfileStatus $status, string $scope): RoleProfile
    {
        return RoleProfile::create(['job_position_id' => $this->position->id, 'organization_id' => $this->organization->id, 'status' => $status, 'responsibility_scope' => $scope]);
    }

    private function page()
    {
        return $this->get(route('backend.job-positions.edit', $this->position))->assertOk();
    }

    public function test_page_describes_the_position_from_the_profile_in_force(): void
    {
        $this->page()->assertSee('Chưa có hồ sơ vị trí')->assertSee('Chưa gắn nghề quốc gia')->assertSee('Xóa vị trí')->assertDontSee('Vị trí này làm gì');

        $this->profile(RoleProfileStatus::Active, 'Mục tiêu đang dùng')->tasks()->create(['name' => 'Soạn kế hoạch năm']);
        $this->profile(RoleProfileStatus::Draft, 'Mục tiêu bản nháp');
        $this->page()->assertSee('Mục tiêu đang dùng')->assertSee('Soạn kế hoạch năm')->assertSee('Hồ sơ khác của vị trí này')->assertSee('v2')
            ->assertDontSee('Mục tiêu bản nháp')->assertDontSee('Hồ sơ chưa ban hành')->assertDontSee('Chưa có hồ sơ vị trí')->assertSee('Không xóa được vì đang có 2 hồ sơ vị trí');
    }

    public function test_a_position_in_use_cannot_be_deleted(): void
    {
        $profile = $this->profile(RoleProfileStatus::Draft, 'M');
        $this->page()->assertSee('Hồ sơ chưa ban hành');
        $this->delete(route('backend.job-positions.destroy', $this->position))->assertSessionHasErrors('position');
        $this->deleteJson(route('backend.job-positions.destroy', $this->position))->assertUnprocessable()->assertJsonPath('message', fn ($text) => str_contains($text, '1 hồ sơ vị trí'));
        $this->assertNotSoftDeleted($this->position);

        $profile->delete();
        $this->delete(route('backend.job-positions.destroy', $this->position))->assertRedirect(route('backend.job-positions.index'));
        $this->assertSoftDeleted($this->position);
    }

    public function test_duplicate_code_is_reported_and_inactive_positions_get_no_new_profile(): void
    {
        $other = $this->position('T-02');
        $save  = fn (array $data) => $this->put(route('backend.job-positions.update', $this->position), $data + ['name' => 'Tên mới', 'code' => 'T-01', 'status' => 'active']);
        $save(['code' => 'T-02'])->assertSessionHasErrors('code');
        $this->post(route('backend.job-positions.store'), ['name' => 'T', 'code' => 'T-02', 'organization_id' => $this->organization->id, 'sector_type' => 'common', 'status' => 'active'])->assertSessionHasErrors('code');

        $ids = fn () => $this->getJson(route('backend.api.job-positions.tree'))->assertOk()->json('data.*.id');
        $this->assertContains($this->position->id, $ids());
        $save(['status' => 'inactive'])->assertSessionHasNoErrors()->assertRedirect(route('backend.job-positions.edit', $this->position));
        $this->assertSame('Tên mới', $this->position->refresh()->name);
        $this->assertNotContains($this->position->id, $ids());
        $this->assertContains($other->id, $ids());
        $this->page()->assertSee('Ngừng sử dụng')->assertDontSee('Chưa có hồ sơ vị trí');
    }

    /** Cây chọn vị trí khi tạo hồ sơ: vị trí riêng nằm dưới tổ chức, báo hồ sơ đã có; không tạo hồ sơ cho tổ chức khác được. */
    public function test_position_tree_groups_by_owner_and_profiles_stay_in_the_owner_organization(): void
    {
        $profile = $this->profile(RoleProfileStatus::Draft, 'M');
        $tree = $this->getJson(route('backend.api.job-positions.tree'))->assertOk()->json();
        $row  = collect($tree['data'])->firstWhere('id', $this->position->id);
        $this->assertSame(["org:{$this->organization->id}", 'Đã có hồ sơ', 1], [$row['parent'], $row['note'], count($row['profiles'])]);
        $ids  = array_column($tree['groups'], 'id');
        $this->assertSame([], array_filter($tree['data'], fn ($item) => ! in_array($item['parent'], $ids, true)));

        $other = Organization::create(['name' => 'Tổ chức khác', 'status' => 'active']);
        $data  = ['job_position_id' => $this->position->id, 'framework_code' => 'PT-KNL'];
        $this->post(route('backend.role-profiles.store'), $data + ['organization_id' => $other->id])->assertSessionHasErrors('job_position_id');
        $this->post(route('backend.role-profiles.store'), $data + ['organization_id' => $this->organization->id])->assertSessionHasErrors('job_position_id'); // đã có hồ sơ
        $profile->delete();
        $this->post(route('backend.role-profiles.store'), $data + ['organization_id' => $this->organization->id])->assertRedirect()->assertSessionHasNoErrors();

        // Quản lý tổ chức chỉ thấy vị trí của mình và vị trí dùng chung.
        $manager = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $manager->forceFill(['two_factor_confirmed_at' => now()])->save();
        $rows = $this->actingAs($manager)->getJson(route('backend.api.job-positions.tree'))->assertOk()->json('data');
        $this->assertSame([], array_diff(array_unique(array_filter(array_column($rows, 'organization_id'))), [$manager->organization_id]));
        $this->assertSame([], array_diff(array_unique(array_merge(...array_map(fn ($item) => array_column($item['profiles'], 'organization_id'), $rows))), [$manager->organization_id]));
    }
}

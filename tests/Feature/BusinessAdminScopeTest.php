<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Models\Candidate;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Quản trị nghiệp vụ và quản lý chỉ làm việc trong đơn vị mình; khung dùng chung và việc liên đơn vị là của super-admin. */
class BusinessAdminScopeTest extends TestCase
{
    use BuildsCoreTwin, DatabaseTransactions;

    private const REASON = ['break_glass_reason' => 'Kiểm tra', 'break_glass_expires_at' => '2099-01-01T00:00:00Z'];

    private function login(User $user): User
    {
        TenantContext::flush();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user = $user->fresh());

        return $user;
    }

    private function super(): User
    {
        return $this->login(User::where('email', 'super-admin@system.local')->firstOrFail());
    }

    public function test_results_and_configuration_of_another_unit_are_closed(): void
    {
        $other    = $this->unit();
        $node     = TwinStateNode::where('organization_id', $other->id)->whereNotNull('current_snapshot_id')->firstOrFail();
        $gap      = GapAnalysis::whereRelation('roleProfile', 'organization_id', $other->id)->firstOrFail();
        $cycle    = AppraisalCycle::where('organization_id', $other->id)->firstOrFail();
        $task     = AppraisalAssignment::where('cycle_id', $cycle->id)->has('form')->firstOrFail();
        $profile  = RoleProfile::where('organization_id', $other->id)->firstOrFail();
        $position = JobPosition::where('organization_id', $other->id)->firstOrFail();
        $shared   = JobPosition::create(['name' => 'Dùng chung', 'code' => 'T-DC', 'sector_type' => 'common', 'status' => 'active']);
        $applicant = Candidate::register(['role_profile_id' => $profile->id, 'applied_on' => '2026-06-30']);
        $before   = [$task->form->status, $position->name, $profile->responsibility_scope];

        foreach (['business_admin', 'org_manager'] as $role) {
            $user = $this->login($this->demo($role));
            $this->get(route('backend.twin.nodes.show', $node))->assertForbidden();
            $this->get(route('backend.gap-analyses.show', $gap))->assertForbidden();
            $this->post(route('backend.gap-analyses.run'), ['person_id' => $gap->person_id])->assertForbidden();
            $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertForbidden();
            $this->get(route('backend.appraisal-cycles.dashboard', $cycle))->assertForbidden();
            $this->get(route('backend.appraisal-cycles.subjects.show', [$cycle, $task->subject_person_id]))->assertForbidden();
            $this->delete(route('backend.appraisal-cycles.destroy', $cycle))->assertForbidden();
            $this->get(route('backend.appraisal-forms.show', $task->form))->assertForbidden();
            $this->post(route('backend.appraisal-forms.void', $task->form))->assertForbidden();
            foreach ([$position, $shared] as $target) {
                $this->get(route('backend.job-positions.edit', $target))->assertForbidden();
                $this->put(route('backend.job-positions.update', $target), ['name' => 'Sửa chéo', 'code' => 'X', 'status' => 'active'])->assertForbidden();
                $this->delete(route('backend.job-positions.destroy', $target))->assertForbidden();
            }
            $this->get(route('backend.role-profiles.edit', $profile))->assertForbidden();
            $this->put(route('backend.role-profiles.update', $profile), ['responsibility_scope' => 'Sửa chéo'])->assertForbidden();
            $this->get(route('backend.candidates.show', $applicant))->assertNotFound();

            // Danh sách và API: gửi mã đơn vị khác lên cũng chỉ nhận dữ liệu của mình.
            $name = $gap->person->full_name;
            $this->get(route('backend.gap-analyses.index'))->assertOk()->assertDontSee($gap->id)->assertDontSee($name);
            $this->get(route('backend.candidates.index'))->assertOk()->assertDontSee($applicant->code);
            $this->get(route('backend.twin.nodes.index', ['organization_id' => $other->id]))->assertOk()->assertDontSee($node->id)->assertDontSee($node->person->full_name);
            foreach (['appraisal-cycles', 'job-positions', 'role-profiles'] as $api) {
                $body = $this->getJson(route("backend.api.{$api}", ['organization_id' => $other->id, 'size' => 100]))->assertOk()->getContent();
                foreach ([$node->id, $cycle->id, $position->id, $shared->id, $profile->id] as $id) {
                    $this->assertStringNotContainsString($id, $body, "{$role} {$api}");
                }
            }
            $this->assertNotContains($other->id, array_column($this->getJson(route('backend.api.job-positions.tree'))->json('data'), 'organization_id'));
            $this->assertNotContains($profile->id, array_column($this->getJson(route('backend.api.role-profiles.competency-sources', ['organization_id' => $other->id]))->json('profiles'), 'id'));

            // Tạo mới: mã đơn vị khác bị bỏ qua, luôn vào đơn vị của người tạo.
            $this->post(route('backend.appraisal-cycles.store'), ['name' => "Chéo {$role}", 'organization_id' => $other->id, 'start_date' => '2027-01-01', 'end_date' => '2027-02-01']);
            $this->post(route('backend.job-positions.store'), ['name' => 'T', 'code' => "T-{$role}", 'organization_id' => $other->id, 'sector_type' => 'common', 'status' => 'active']);
            $this->assertSame([$user->organization_id, $user->organization_id], [AppraisalCycle::where('name', "Chéo {$role}")->sole()->organization_id, JobPosition::where('code', "T-{$role}")->sole()->organization_id]);
        }
        $this->assertSame($before, [$task->form->fresh()->status, $position->fresh()->name, $profile->fresh()->responsibility_scope]);
    }

    /** Vai trò gán ở đơn vị nhà: là thành viên đơn vị khác hay được mời chấm hộ không biến thành quyền quản lý ở đó. */
    public function test_role_does_not_travel_to_another_unit(): void
    {
        $manager = $this->user('quan-ly-1');
        $agency  = $this->unit(SeedCoreTwin::AGENCY);
        $manager->person->memberships()->create(['organization_id' => $agency->id, 'role_id' => $manager->person->memberships()->value('role_id'), 'effective_from' => now()->subDay(), 'status' => 'active']);
        $cycle = AppraisalCycle::where('organization_id', $agency->id)->has('assignments')->firstOrFail();
        $node  = TwinStateNode::where('organization_id', $agency->id)->firstOrFail();
        $task  = AppraisalAssignment::where('cycle_id', $cycle->id)->has('form')->firstOrFail();
        $task->forceFill(['assessor_person_id' => $manager->person->id])->saveQuietly();

        $this->as('quan-ly-1');
        $header = ['X-Organization-ID' => $agency->id];
        $this->get(route('backend.appraisal-cycles.edit', $cycle), $header)->assertForbidden();
        $this->get(route('backend.twin.nodes.show', $node), $header)->assertForbidden();
        $this->get(route('backend.appraisal-forms.show', $task->form), $header)->assertOk()->assertDontSee(route('backend.appraisal-forms.void', $task->form));
        $this->post(route('backend.appraisal-forms.void', $task->form), [], $header)->assertForbidden();
        $this->post(route('backend.appraisal-forms.complete', $task->form), [], $header)->assertForbidden();

        $own = AppraisalCycle::where('organization_id', $this->unit()->id)->firstOrFail();
        $this->get(route('backend.appraisal-cycles.edit', $own))->assertOk();
    }

    public function test_shared_framework_belongs_to_the_system_level(): void
    {
        $home    = $this->demo('business_admin')->organization_id;
        $make    = fn (string $code, ?string $owner) => CompetencyFramework::create(['code' => $code, 'version' => 'v1.0', 'name' => $code, 'status' => 'draft', 'organization_id' => $owner]);
        $shared  = $make('T-CHUNG', null);
        $foreign = $make('T-LA', $this->unit()->id);
        $own     = $make('T-MINH', $home);
        $url     = fn (string $name, CompetencyFramework $f) => route("backend.competency-frameworks.{$name}", $f);

        $this->login($this->demo('business_admin'));
        $this->get($url('edit', $shared))->assertOk()->assertDontSee('Lưu thông tin'); // vẫn đọc được để chọn cho vị trí
        $this->get($url('edit', $foreign))->assertForbidden();
        $this->get($url('edit', $own))->assertOk();
        $rows = $this->get(route('backend.competency-frameworks.index'))->assertOk()->viewData('rows');
        $this->assertSame([true, false, true], array_map(fn ($code) => $rows->contains('code', $code), ['T-CHUNG', 'T-LA', 'T-MINH']));
        foreach ([$shared, $foreign] as $framework) {
            $this->put($url('update', $framework), ['name' => 'Sửa'])->assertForbidden();
            $this->post($url('submit', $framework))->assertForbidden();
            $this->post($url('new-version', $framework), ['version' => 'v2.0'])->assertForbidden();
            $framework->forceFill(['status' => 'in_review', 'submitted_by' => User::where('email', 'admin@system.local')->value('id')])->saveQuietly();
            $this->post($url('approve', $framework))->assertForbidden();
            $this->post($url('return', $framework), ['reason' => 'x'])->assertForbidden();
            $framework->forceFill(['status' => 'draft', 'submitted_by' => null])->saveQuietly();
            $this->delete($url('destroy', $framework))->assertForbidden();
        }
        // Khung của mình không biến thành khung dùng chung hay khung của đơn vị khác; cũng không tạo mới theo cách đó.
        foreach (['shared', $this->unit()->id] as $owner) {
            $this->put($url('update', $own), ['owner' => $owner, 'name' => 'T'])->assertSessionHasErrors('owner');
            $this->post(route('backend.competency-frameworks.store'), ['owner' => $owner, 'code' => 'T-MOI', 'version' => 'v1.0', 'name' => 'T'])->assertSessionHasErrors('owner');
        }
        $this->put($url('update', $own), ['owner' => $home, 'name' => 'Tên mới'])->assertSessionHasNoErrors();

        // Nạp file vào khung dùng chung đã có: mã trong file quyết định chủ khung, không phải ô chọn.
        $file = fn () => UploadedFile::fake()->createWithContent('k.json', json_encode(['format' => FrameworkContent::FORMAT, 'framework' => ['code' => 'T-CHUNG', 'version' => 'v1.0', 'name' => 'Đè'], 'standards' => []]));
        $this->followingRedirects()->post(route('backend.competency-frameworks.import.store'), ['file' => $file(), 'owner' => $home])->assertSee('khung riêng của tổ chức mình');
        $this->assertSame('T-CHUNG', $shared->fresh()->name);

        $this->super();
        $this->put($url('update', $shared), ['name' => 'Cấp hệ thống sửa'])->assertSessionHasNoErrors();
        $this->assertSame('Cấp hệ thống sửa', $shared->fresh()->name);
    }

    public function test_super_admin_crosses_units_only_with_a_reason(): void
    {
        $gap  = GapAnalysis::whereRelation('roleProfile', 'organization_id', $this->unit()->id)->where('person_id', $this->person('P01')->id)->firstOrFail();
        $form = AppraisalAssignment::where('subject_person_id', $gap->person_id)->has('form')->firstOrFail()->form;
        $this->super();
        foreach ([route('backend.gap-analyses.index'), route('backend.gap-analyses.show', $gap), route('backend.appraisal-forms.show', $form)] as $url) {
            $this->get($url)->assertRedirect(route('break-glass.create'));
        }
        $this->assertStringNotContainsString($this->person('P01')->full_name, $this->get(route('backend.twin.nodes.index'))->assertOk()->getContent());
        $this->withSession(self::REASON);
        foreach ([route('backend.gap-analyses.show', $gap), route('backend.appraisal-forms.show', $form)] as $url) {
            $this->get($url)->assertOk();
        }
        $this->assertDatabaseHas('activity_log', ['module' => 'security', 'subject_id' => $gap->id, 'purpose' => 'Kiểm tra']);
    }

    public function test_business_admin_still_works_inside_their_unit(): void
    {
        $user = $this->login($this->demo('business_admin'));
        $position = JobPosition::create(['organization_id' => $user->organization_id, 'name' => 'Của mình', 'code' => 'T-CM', 'sector_type' => 'common', 'status' => 'active']);
        $this->get(route('backend.job-positions.edit', $position))->assertOk();
        $this->getJson(route('backend.api.job-positions', ['search' => 'T-CM']))->assertOk()->assertJsonPath('data.0.id', $position->id);
        $this->get(route('backend.twin.nodes.index'))->assertOk()->assertDontSee('filter-organization');
        foreach (['job-positions.create', 'role-profiles.create', 'appraisal-cycles.create', 'competency-frameworks.create', 'gap-analyses.index', 'candidates.index'] as $page) {
            $this->get(route("backend.{$page}"))->assertOk()->assertDontSee($this->unit()->name);
        }
    }
}

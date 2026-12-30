<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\TestCase;

/** Tạo hồ sơ vị trí: cho biết khung của tổ chức và chép năng lực từ hồ sơ cùng tổ chức. */
class RoleProfileCopyCompetenciesTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $organization;

    private RoleProfile $source;

    private array $codes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login('business_admin@demo.test');
        $this->organization = Organization::create(['name' => 'Tổ chức A', 'status' => 'active']);
        $this->source       = $this->profile($this->organization, 'Vị trí nguồn');
        $standards          = CompetencyFramework::where('code', 'PT-KNL')->firstOrFail()->competencyVersions()->with('competency')->limit(2)->get()->pluck('competency');
        $this->codes        = $standards->pluck('code')->all();
        foreach ($standards as $i => $standard) {
            $this->source->competencies()->create(['competency_id' => $standard->id, 'competency_label' => $standard->name, 'min_level' => 2 + $i, 'target_level' => 3 + $i, 'is_mandatory' => $i === 0]);
            $this->source->issues()->create(['issue_key' => "T-{$i}", 'field' => "competencies.{$standard->code}", 'location' => 'Mục 7', 'severity' => 'high', 'kind' => 'T', 'note' => 'T', 'status' => $i ? 'kept' : 'open']);
        }
        $this->source->issues()->create(['issue_key' => 'T-khac', 'field' => 'responsibility_scope', 'location' => 'Mục 1', 'severity' => 'high', 'kind' => 'T', 'note' => 'T']);
    }

    private function login(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user);

        return $user;
    }

    private function profile(Organization $organization, string $name, Status $status = Status::Draft): RoleProfile
    {
        return RoleProfile::create(['job_position_id' => $this->position($name)->id, 'organization_id' => $organization->id, 'framework_code' => 'PT-KNL', 'status' => $status]);
    }

    private function position(string $name): JobPosition
    {
        return JobPosition::create(['name' => $name, 'code' => 'T-' . uniqid(), 'sector_type' => 'common', 'status' => 'active']);
    }

    private function store(?RoleProfile $source, ?Organization $organization = null, string $framework = 'PT-KNL')
    {
        $position = $this->position('Vị trí mới');

        return [$position, $this->post(route('backend.role-profiles.store'), ['job_position_id' => $position->id, 'framework_code' => $framework, 'organization_id' => ($organization ?? $this->organization)->id, 'copy_from' => $source?->id ?? ''])];
    }

    public function test_competencies_and_their_open_issues_are_copied(): void
    {
        $this->get(route('backend.role-profiles.create'))->assertOk()->assertSee('Chép năng lực từ vị trí tương tự');
        [$position, $response] = $this->store($this->source);
        $new = RoleProfile::where('job_position_id', $position->id)->sole();
        $response->assertSessionHasNoErrors()->assertRedirect(route('backend.role-profiles.edit', $new) . '#nang-luc');

        $levels = fn (RoleProfile $profile) => $profile->competencies()->orderBy('min_level')->get()->map->only(['competency_id', 'min_level', 'target_level', 'is_mandatory'])->all();
        $this->assertSame($levels($this->source), $levels($new));
        $this->assertCount(2, $levels($new));
        // Chỉ điểm còn mở của năng lực được chép mới đi theo.
        $this->assertSame(["competencies.{$this->codes[0]}"], $new->issues()->pluck('field')->all());
        $this->assertSame(3, $this->source->issues()->count());

        [$position] = $this->store(null);
        $this->assertSame(0, RoleProfile::where('job_position_id', $position->id)->sole()->competencies()->count());
    }

    public function test_source_must_be_a_usable_profile_of_the_same_organization(): void
    {
        $other = Organization::create(['name' => 'Tổ chức B', 'status' => 'active']);
        foreach ([[$this->source, $other], [$this->profile($this->organization, 'Trống'), null]] as [$source, $organization]) {
            [$position, $response] = $this->store($source, $organization);
            $response->assertSessionHasErrors('copy_from');
            $this->assertFalse(RoleProfile::where('job_position_id', $position->id)->exists());
        }
        $this->store($this->source, framework: 'TCF-01')[1]->assertSessionHasErrors('copy_from'); // năng lực ngoài khung đã chọn
        $this->store(null, framework: '')[1]->assertSessionHasErrors('framework_code');
        $this->source->update(['status' => Status::Retired]);
        $this->store($this->source)[1]->assertSessionHasErrors('copy_from');
    }

    public function test_sources_are_limited_to_the_organization(): void
    {
        $sources = fn (?string $id) => $this->getJson(route('backend.api.role-profiles.competency-sources', ['organization_id' => $id]))->assertOk();
        $json    = $sources($this->organization->id)->assertJsonCount(1, 'profiles')->assertJsonPath('profiles.0.id', $this->source->id)->assertJsonPath('profiles.0.text', 'Vị trí nguồn (v1, 2 năng lực)')->json();
        $this->assertSame(['PT-KNL', 'PT-KNL'], [$json['framework'], $json['profiles'][0]['framework']]);
        $this->assertSame(['Thực hành đến Thành thạo', 'Thành thạo đến Chuyên gia'], array_keys($json['profiles'][0]['levels']));
        $sources(null)->assertExactJson(['framework' => null, 'own' => false, 'frameworks' => [], 'profiles' => []]);

        // Quản lý tổ chức không xem được tổ chức khác dù gửi mã của tổ chức đó.
        $manager = $this->login('org_manager@demo.test');
        $ids     = array_column($sources($this->organization->id)->json('profiles'), 'id');
        $this->assertNotContains($this->source->id, $ids);
        $this->assertSame(count($ids), RoleProfile::whereKey($ids)->where('organization_id', $manager->organization_id)->count());
    }
}

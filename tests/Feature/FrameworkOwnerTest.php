<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Actions\CreateNewFrameworkVersionAction;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Services\FrameworkContent;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\TestCase;

/** Khung riêng của một tổ chức chỉ tổ chức đó dùng được; khung dùng chung thì ai cũng dùng được. */
class FrameworkOwnerTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $mine;

    private Organization $other;

    private CompetencyFramework $framework;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
        [$this->mine, $this->other] = array_map(fn ($name) => Organization::create(['name' => $name, 'status' => 'active']), ['Tổ chức có khung', 'Tổ chức khác']);
        $this->post(route('backend.competency-frameworks.store'), ['owner' => $this->mine->id, 'code' => 'T-RIENG', 'version' => 'v1.0', 'name' => 'Khung riêng'])->assertSessionHasNoErrors();
        $this->framework = CompetencyFramework::where('code', 'T-RIENG')->sole();
    }

    private function profile(Organization $organization, string $framework)
    {
        $position = JobPosition::create(['name' => 'T', 'code' => 'T-' . uniqid(), 'sector_type' => 'common', 'status' => 'active']);

        return $this->post(route('backend.role-profiles.store'), ['job_position_id' => $position->id, 'framework_code' => $framework, 'organization_id' => $organization->id])->assertRedirect();
    }

    public function test_only_the_owner_can_choose_a_private_framework(): void
    {
        $this->assertSame($this->mine->id, $this->framework->organization_id);
        $sources = fn ($org) => $this->getJson(route('backend.api.role-profiles.competency-sources', ['organization_id' => $org->id]))->assertOk()->json();
        $mine    = $sources($this->mine);
        $other   = $sources($this->other);
        $this->assertSame(['T-RIENG', true], [$mine['framework'], $mine['own']]); // khung riêng được điền sẵn dù chưa hồ sơ nào dùng
        $this->assertNull($other['framework']);
        $this->assertContains('PT-KNL', array_column($other['frameworks'], 'value'));
        $this->assertNotContains('T-RIENG', array_column($other['frameworks'], 'value'));

        $this->profile($this->other, 'T-RIENG')->assertSessionHasErrors('framework_code');
        $this->profile($this->mine, 'T-RIENG')->assertSessionHasNoErrors();
        $this->profile($this->other, 'PT-KNL')->assertSessionHasNoErrors();
        $this->put(route('backend.role-profiles.framework', RoleProfile::where('organization_id', $this->other->id)->sole()), ['framework_code' => 'T-RIENG'])->assertSessionHasErrors('framework_code');
        $rows = $this->get(route('backend.competency-frameworks.index'))->assertOk()->viewData('rows');
        $this->assertSame('Tổ chức có khung', $rows->firstWhere('code', 'T-RIENG')['owner']);
    }

    public function test_owner_is_shared_by_versions_and_locked_when_in_use_or_issued(): void
    {
        $edit = route('backend.competency-frameworks.edit', $this->framework);
        $save = fn (string $owner) => $this->put(route('backend.competency-frameworks.update', $this->framework), ['owner' => $owner, 'name' => 'Khung riêng'])->assertRedirect();
        $this->get($edit)->assertOk()->assertSee('Khung của tổ chức nào');
        $save('khong-co')->assertSessionHasErrors('owner');
        $save('shared')->assertSessionHasNoErrors();
        $this->assertNull($this->framework->refresh()->organization_id);

        // Tổ chức khác đang theo khung thì không gắn riêng được.
        $this->profile($this->other, 'T-RIENG')->assertSessionHasNoErrors();
        $save($this->mine->id)->assertSessionHasErrors();
        $save($this->other->id)->assertSessionHasNoErrors();

        $next = app(CreateNewFrameworkVersionAction::class)->handle($this->framework->refresh(), 'v2.0');
        $this->assertSame($this->other->id, $next->organization_id);
        $this->get($edit)->assertOk()->assertDontSee('Khung của tổ chức nào');
        $save('shared')->assertSessionHasErrors();
        $this->assertSame($this->other->id, $this->framework->refresh()->organization_id);

        DB::table('competency_frameworks')->where('id', $next->id)->update(['status' => 'active']);
        $this->assertThrows(fn () => $next->refresh()->update(['organization_id' => null]), DomainException::class);
        $this->assertThrows(fn () => DB::table('competency_frameworks')->where('id', $next->id)->update(['organization_id' => null]), QueryException::class);
    }

    public function test_import_asks_for_the_owner_only_when_the_framework_is_new(): void
    {
        $upload = fn (string $code, string $version, array $more = []) => $this->followingRedirects()->post(route('backend.competency-frameworks.import.store'), $more + ['file' => UploadedFile::fake()
            ->createWithContent('k.json', json_encode(['format' => FrameworkContent::FORMAT, 'framework' => compact('code', 'version') + ['name' => 'Từ file'], 'standards' => []]))]);

        $upload('T-MOI', 'v1.0')->assertSee('Hãy chọn khung của tổ chức nào');
        $upload('T-MOI', 'v1.0', ['owner' => $this->other->id])->assertSee('Khung của: Tổ chức khác')->assertSee('Ghi vào bản nháp');
        $upload('T-RIENG', 'v2.0')->assertSee('Khung của: Tổ chức có khung')->assertDontSee('giữ nguyên chủ cũ');
        $upload('T-RIENG', 'v2.0', ['owner' => 'shared'])->assertSee('giữ nguyên chủ cũ');
    }
}

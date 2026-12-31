<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\BuildsWorkers;
use Tests\TestCase;

class GapAnalysisVisibilityTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private function index(string $email)
    {
        TenantContext::flush();

        return $this->actingAs(User::where('email', $email)->firstOrFail())->get('/dashboard/gap-analyses')->assertOk();
    }

    private function profileOf(Person $person): RoleProfile
    {
        $organizationId = $person->memberships()->activeNow()->value('organization_id');
        Organization::findOrFail($organizationId)->markSynthetic();
        $person->markSynthetic();
        $this->twinConsent($person, Organization::findOrFail($organizationId));

        return RoleProfile::where('organization_id', $organizationId)->first() ?? RoleProfile::create(['organization_id' => $organizationId, 'job_position_id' => JobPosition::firstOrFail()->id, 'status' => 'draft']);
    }

    private function report(Person $person): GapAnalysis
    {
        return GapAnalysis::create(['person_id' => $person->id, 'role_profile_id' => $this->profileOf($person)->id, 'analyzed_at' => now(), 'status' => 'draft']);
    }

    public function test_individual_sees_only_their_own_reports(): void
    {
        $own       = $this->report(Person::whereHas('user', fn ($q) => $q->where('email', 'nguyenvana@agroviet.test'))->firstOrFail());
        $colleague = Person::whereHas('user', fn ($q) => $q->where('email', 'tranthib@agroviet.test'))->firstOrFail();
        $other     = $this->report($colleague);

        $this->index('nguyenvana@agroviet.test')->assertSee("gap-analyses/{$own->id}")->assertDontSee($other->id)->assertDontSee($colleague->id)->assertDontSee($colleague->full_name);
        // Quản lý vẫn thấy cả tổ chức mình, không thấy tổ chức khác.
        $this->index('tranthib@agroviet.test')->assertSee($own->id)->assertSee($other->id)->assertDontSee('Người mẫu thí điểm');
        // Tài khoản cá nhân chưa có hồ sơ thì danh sách trống.
        $this->index('individual@demo.test')->assertDontSee($own->id)->assertDontSee($other->id);
    }

    public function test_manager_runs_only_for_people_of_their_organization(): void
    {
        $manager = User::where('email', 'tranthib@agroviet.test')->firstOrFail();
        $own     = Person::whereHas('user', fn ($q) => $q->where('email', 'nguyenvana@agroviet.test'))->firstOrFail();
        $foreign = Person::whereHas('memberships', fn ($q) => $q->activeNow()->where('organization_id', '!=', $manager->organization_id))
            ->whereDoesntHave('memberships', fn ($q) => $q->activeNow()->where('organization_id', $manager->organization_id))->firstOrFail();
        $report  = $this->report($foreign);

        TenantContext::flush();
        $this->actingAs($manager)->post(route('backend.gap-analyses.run'), ['person_id' => $foreign->id])->assertForbidden();
        $this->assertSame('draft', $report->fresh()->status->value);

        TenantContext::flush();
        $this->actingAs($manager)->post(route('backend.gap-analyses.run'), ['person_id' => $own->id])->assertRedirect();
    }
}

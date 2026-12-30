<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\IndustrialZone;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class AreaScopeTest extends TestCase
{
    use DatabaseTransactions;

    private Organization $org;

    private ReportingPeriod $period;

    private array $wards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org    = Organization::where('slug', 'demo')->firstOrFail();
        $this->period = ReportingPeriod::create(['code' => 'TEST-B9', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->wards  = Ward::where('province_code', '25')->where('is_active', true)->orderBy('ward_code')->limit(2)->pluck('ward_code')->all();
    }

    private function officer(string $role, array $wards = [], array $zones = []): User
    {
        $user = User::create(['name' => $role, 'email' => uniqid() . '@example.test', 'password' => 'x', 'organization_id' => $this->org->id, 'email_verified_at' => now()]);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($this->org->id);
        $user->assignRole($role);
        $user->wards()->sync($wards);
        $user->industrialZones()->sync($zones);

        return $user->fresh();
    }

    private function person(string $number, ?string $ward): ?LaborProfile
    {
        $person = Person::create(['full_name' => "Người {$number}"]);
        Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', "PHIEU-{$number}");
        PersonIdentifier::register($person, $number);

        return $ward === '-' ? null : LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'birth_year' => 1990, 'ward_code' => $ward]);
    }

    private function zone(string $code): IndustrialZone
    {
        return IndustrialZone::create(['code' => $code, 'name' => "KCN {$code}", 'zone_type' => \App\Enums\IndustrialZoneType::cases()[0], 'province_code' => '25', 'legal_basis' => 'T']);
    }

    public function test_ward_officer_only_reaches_profiles_and_consents_of_assigned_wards(): void
    {
        $mine    = $this->person('999955550001', $this->wards[0]);
        $other   = $this->person('999955550002', $this->wards[1]);
        $unknown = $this->person('999955550003', null);
        $this->person('999955550004', '-');
        $index = route('backend.labor-profiles.index', ['period' => $this->period->id]);

        $this->actingAs($this->officer('ward_officer', [$this->wards[0]]));
        $this->get($index)->assertOk()->assertSee(route('backend.labor-profiles.show', $mine))
            ->assertDontSee(route('backend.labor-profiles.show', $other))->assertDontSee(route('backend.labor-profiles.show', $unknown));
        $this->get(route('backend.labor-profiles.show', $mine))->assertOk();
        foreach ([$other, $unknown] as $profile) {
            $this->get(route('backend.labor-profiles.show', $profile))->assertNotFound();
            $this->get(route('backend.labor-profiles.edit', $profile))->assertNotFound();
            $this->put(route('backend.labor-profiles.update', $profile), ['ward_code' => $this->wards[0]])->assertNotFound();
        }

        $this->put(route('backend.labor-profiles.update', $mine), ['ward_code' => $this->wards[1]])->assertSessionHasErrors('ward_code');
        $new = ['national_id' => '999955550004', 'period_id' => $this->period->id];
        $this->post(route('backend.labor-profiles.store'), $new)->assertSessionHasErrors('ward_code');
        $this->post(route('backend.labor-profiles.store'), [...$new, 'ward_code' => $this->wards[1]])->assertSessionHasErrors('ward_code');
        $this->post(route('backend.labor-profiles.store'), [...$new, 'ward_code' => $this->wards[0]])->assertSessionHasNoErrors();

        $this->get(route('backend.paper-consents.index'))->assertOk()->assertSee('PHIEU-999955550001')->assertDontSee('PHIEU-999955550002');
        $this->post(route('backend.paper-consents.withdraw', $other->person->consents()->sole()), ['reference' => 'X'])->assertNotFound();
        $this->get(route('backend.supply-demand.index'))->assertForbidden();
        $this->get(route('backend.recruitment-demands.index'))->assertForbidden();

        // Chưa gán xã thì không thấy gì.
        $this->actingAs($this->officer('ward_officer'))->get($index)->assertOk()->assertDontSee(route('backend.labor-profiles.show', $mine));
        $this->get(route('backend.labor-profiles.show', $mine))->assertNotFound();
    }

    public function test_demands_are_reviewed_by_zone_or_province(): void
    {
        [$zoneA, $zoneB] = [$this->zone('TA'), $this->zone('TB')];
        $orgs = Organization::where('is_system', false)->where('id', '!=', $this->org->id)->limit(2)->get();
        DB::table('organizations')->where('id', $orgs[0]->id)->update(['industrial_zone_id' => $zoneA->id]);
        DB::table('organizations')->where('id', $orgs[1]->id)->update(['industrial_zone_id' => $zoneB->id]);
        [$a, $b] = $orgs->map(fn ($org) => RecruitmentDemand::create([
            'organization_id' => $org->id, 'period_id' => $this->period->id, 'quantity' => 10, 'ward_code' => $this->wards[0],
            'job_category_id' => JobCategory::where('code', '2152')->value('id'), 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id'),
        ]))->all();
        $index   = route('backend.recruitment-demands.index', ['period' => $this->period->id]);
        $confirm = fn (array $ids) => $this->post(route('backend.recruitment-demands.confirm'), ['ids' => $ids]);

        $this->actingAs($this->officer('zone_manager'))->get($index)->assertOk()->assertDontSee($orgs[0]->name);
        $confirm([$a->id])->assertNotFound();

        $this->actingAs($this->officer('zone_manager', zones: [$zoneA->id]))->get($index)->assertOk()->assertSee($orgs[0]->name)->assertDontSee($orgs[1]->name);
        $confirm([$a->id, $b->id])->assertNotFound();
        $this->assertSame('du_kien', $a->fresh()?->status->value ?? RecruitmentDemand::withoutTenant()->find($a->id)->status->value);
        $confirm([$a->id])->assertSessionHasNoErrors();
        $this->post(route('backend.recruitment-demands.store'), [])->assertForbidden();
        $this->get(route('backend.labor-profiles.index'))->assertForbidden();

        $this->actingAs($this->officer('labor_department'))->get($index)->assertOk()->assertSee($orgs[0]->name)->assertSee($orgs[1]->name);
        $confirm([$b->id])->assertSessionHasNoErrors();
        $this->assertSame(['da_xac_nhan'], RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->get()->map(fn ($d) => $d->status->value)->unique()->all());
        $this->get(route('backend.supply-demand.index'))->assertOk();
    }

    public function test_only_system_admin_assigns_areas(): void
    {
        $form = fn (array $data) => ['name' => 'Cán bộ thử', 'email' => 'can.bo.thu.b9@gmail.com', 'password' => 'Matkhau123', 'password_confirmation' => 'Matkhau123',
            'organization_id' => $this->org->id, 'org_role' => 'member', 'is_active' => 1, ...$data];
        \Illuminate\Support\Facades\Notification::fake();

        $this->actingAs(User::where('email', 'org_manager@demo.test')->firstOrFail());
        foreach (['ward_officer', 'zone_manager', 'labor_department', 'regulator'] as $role) {
            $this->post(route('backend.users.store'), $form(['system_role' => $role, 'ward_codes' => [$this->wards[0]]]))->assertForbidden();
        }
        $foreign = Organization::where('is_system', false)->where('id', '!=', $this->org->id)->value('id');
        $this->post(route('backend.users.store'), $form(['system_role' => 'org_manager', 'organization_id' => $foreign]))->assertForbidden();
        $officer = $this->officer('ward_officer', [$this->wards[0]]);
        $this->put(route('backend.users.update', $officer), $form(['system_role' => 'individual']))->assertForbidden();

        $admin = User::where('email', 'admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin)->get(route('backend.users.create'))->assertOk()->assertSee('ward_codes[]', false);
        $this->post(route('backend.users.store'), $form(['system_role' => 'ward_officer']))->assertSessionHasErrors('ward_codes');
        $this->post(route('backend.users.store'), $form(['system_role' => 'ward_officer', 'ward_codes' => ['00000']]))->assertSessionHasErrors('ward_codes.0');
        $this->post(route('backend.users.store'), $form(['system_role' => 'ward_officer', 'ward_codes' => $this->wards]))->assertSessionHasNoErrors();
        $user = User::where('email', 'can.bo.thu.b9@gmail.com')->sole();
        $this->assertEqualsCanonicalizing($this->wards, $user->wards()->pluck('wards.ward_code')->all());
        $this->assertDatabaseHas('activity_log', ['action' => 'user.areas_changed', 'subject_id' => $user->id]);

        $this->get(route('backend.users.edit', $user))->assertOk();
        $this->put(route('backend.users.update', $user), $form(['system_role' => 'individual', 'password' => '', 'password_confirmation' => '', 'ward_codes' => $this->wards]))->assertSessionHasNoErrors();
        $this->assertSame(0, $user->wards()->count());
    }

    public function test_super_admin_reaches_everything_in_every_organization(): void
    {
        $profile = $this->person('999955550001', $this->wards[0]);
        $this->person('999955550002', '-');
        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail())
            ->withSession(['break_glass_reason' => 'Kiểm tra toàn quyền', 'break_glass_expires_at' => now()->addMinutes(20)->toISOString()]);

        $failed = [];
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            if (in_array('GET', $route->methods(), true) && str_starts_with($route->uri(), 'dashboard') && ! str_contains($route->uri(), '{')) {
                $status = $this->get('/' . $route->uri())->getStatusCode();
                if ($status >= 400 && $status !== 503) { // 503 = trang giữ chỗ "Module đang phát triển"
                    $failed[$route->uri()] = $status;
                }
            }
        }
        $this->assertSame([], $failed);

        $this->get(route('backend.labor-profiles.show', $profile))->assertOk();
        $this->put(route('backend.labor-profiles.update', $profile), ['birth_year' => 1985, 'ward_code' => $this->wards[1]])->assertSessionHasNoErrors();
        $this->assertSame(1985, $profile->fresh()->birth_year);
        $this->post(route('backend.labor-profiles.store'), ['national_id' => '999955550002', 'period_id' => $this->period->id])->assertSessionHasNoErrors();
        $this->get(route('backend.paper-consents.index'))->assertOk()->assertSee('PHIEU-999955550001');
        $this->get(route('backend.paper-consents.create'))->assertOk()->assertSee('name="organization_id"', false);
        $paper = ['full_name' => 'Người mới', 'national_id' => '999955550005', 'categories' => ['national_id'], 'proof_reference' => 'P5', 'signed_on' => now()->toDateString()];
        $this->post(route('backend.paper-consents.store'), $paper)->assertSessionHasErrors('organization_id');
        $this->post(route('backend.paper-consents.store'), [...$paper, 'organization_id' => $this->org->id])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('consents', ['proof_reference' => 'P5', 'organization_id' => $this->org->id]);

        $row = ['period_id' => $this->period->id, 'job_category_id' => JobCategory::where('code', '2152')->value('id'), 'ward_code' => $this->wards[0], 'quantity' => 5];
        $this->post(route('backend.recruitment-demands.store'), $row)->assertSessionHasErrors('organization_id');
        $this->post(route('backend.recruitment-demands.store'), [...$row, 'organization_id' => $this->org->id])->assertSessionHasNoErrors();
        $demand = RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->put(route('backend.recruitment-demands.update', $demand), ['quantity' => 6])->assertSessionHasNoErrors();
        $this->post(route('backend.recruitment-demands.cancel', $demand))->assertSessionHasNoErrors();
        $this->post(route('backend.recruitment-demands.reopen', $demand))->assertSessionHasNoErrors();
        $this->post(route('backend.reporting-periods.submit', $this->period))->assertSessionHasNoErrors();
    }

    public function test_phase_two_menu_is_hidden_but_routes_still_work(): void
    {
        $admin = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $names = ['scoring-rule-families', 'evidences', 'evidence-verifications', 'appraisal-cycles'];
        $page  = route('backend.my-consents.index');

        foreach ($names as $name) {
            $this->actingAs($admin)->get($page)->assertDontSee('href="' . route("backend.{$name}.index") . '"', false);
        }
        $this->get($page)->assertSee('href="' . route('backend.competency-frameworks.index') . '"', false); // danh mục, không có điểm cá nhân
        $this->get(route('backend.appraisal-cycles.index'))->assertOk();
        config(['navigation.show_phase_two' => true]);
        $this->get($page)->assertSee('href="' . route('backend.appraisal-cycles.index') . '"', false);
    }
}

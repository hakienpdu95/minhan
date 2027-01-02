<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose as Purpose;
use App\Enums\DataCategory as Category;
use App\Enums\PermissionEnum;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class PaperConsentAndLaborProfileTest extends TestCase
{
    use DatabaseTransactions;

    private const NUMBER = '999955550001';

    private function staff(): User
    {
        $user = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($user->organization_id);

        return $user;
    }

    private function submit(array $override = []): TestResponse
    {
        return $this->post(route('backend.paper-consents.store'), [
            'full_name' => 'Nguyễn Thử', 'national_id' => self::NUMBER, 'proof_reference' => 'P-01',
            'signed_on' => today()->subDays(5)->toDateString(),
            'categories' => ['national_id', 'labor_profile', 'ethnicity'], ...$override,
        ]);
    }

    private function profile(Person $person, array $data = []): LaborProfile
    {
        $period = ReportingPeriod::firstOrCreate(['code' => 'TEST-B5'], ['name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);

        return LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'birth_year' => 1990, ...$data]);
    }

    public function test_both_screens_are_closed_to_other_roles(): void
    {
        foreach (['individual', 'regulator', 'org_manager'] as $name) {
            $user = User::where('email', "{$name}@demo.test")->firstOrFail();
            $this->actingAs($user)->get(route('backend.paper-consents.index'))->assertForbidden();
            $this->get(route('backend.labor-profiles.index'))->assertForbidden();
        }
        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail())
            ->get(route('backend.labor-profiles.index'))->assertRedirect(route('break-glass.create'));
    }

    public function test_paper_form_creates_person_and_scoped_consent(): void
    {
        $this->actingAs($staff = $this->staff())->get(route('backend.paper-consents.index'))->assertOk();
        $this->submit()->assertSessionHasNoErrors();

        $person  = PersonIdentifier::findPersonByValue(self::NUMBER);
        $consent = $person->consents()->sole();
        $this->assertSame($staff->id, $consent->recorded_by);
        $this->assertSame(today()->subDays(5)->toDateString(), $consent->granted_at->toDateString());
        $this->assertTrue($person->allows(Category::Ethnicity, Purpose::LaborStatistics));
        $this->assertFalse($person->allows(Category::Disability, Purpose::LaborStatistics));
        $this->get(route('backend.paper-consents.index'))->assertSee('Nguyễn Thử')->assertSee('0001')->assertDontSee(self::NUMBER);
    }

    public function test_paper_form_rejects_bad_input(): void
    {
        $this->actingAs($this->staff());
        $before = Person::count();

        $this->submit(['national_id' => '001099000001'])->assertSessionHasErrors(); // số thật
        $this->submit(['national_id' => '123'])->assertSessionHasErrors('national_id');
        $this->assertArrayNotHasKey('national_id', session()->getOldInput());
        $this->submit(['categories' => ['labor_profile']])->assertSessionHasErrors();
        $this->submit(['signed_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('signed_on');
        $this->assertSame($before, Person::count());

        $this->submit()->assertSessionHasNoErrors();
        $this->submit(['full_name' => 'Người Khác'])->assertSessionHasErrors();
        $this->submit(['full_name' => ' nguyễn  thử '])->assertSessionHasNoErrors();
        $this->submit(['signed_on' => today()->subDays(9)->toDateString()])->assertSessionHasErrors();

        PersonIdentifier::findPersonByValue(self::NUMBER)->update(['user_id' => User::where('email', 'regulator@demo.test')->value('id')]);
        $this->submit()->assertSessionHasNoErrors(); // có tài khoản vẫn ký giấy được
    }

    public function test_old_paper_cannot_revive_withdrawn_consent(): void
    {
        $this->actingAs($this->staff());
        $this->submit();
        $consent = PersonIdentifier::findPersonByValue(self::NUMBER)->consents()->sole();
        $url     = route('backend.paper-consents.withdraw', $consent);

        $this->post($url)->assertSessionHasErrors('reference');
        $this->post($url, ['reference' => 'YC-1', 'category' => 'ethnicity'])->assertSessionHasNoErrors();
        $this->submit(['signed_on' => today()->subDay()->toDateString()])->assertSessionHasErrors();
        $this->post($url, ['reference' => 'YC-2'])->assertSessionHasNoErrors();
        $this->assertNotNull($consent->fresh()->withdrawn_at);
        $this->submit()->assertSessionHasErrors();
        $this->submit(['signed_on' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_profiles_disappear_on_withdrawal_and_are_limited_to_own_organization(): void
    {
        $this->actingAs($this->staff());
        $this->submit();
        $person  = PersonIdentifier::findPersonByValue(self::NUMBER);
        $profile = $this->profile($person);
        $show    = route('backend.labor-profiles.show', $profile);
        $index   = route('backend.labor-profiles.index', ['period' => $profile->period_id]);

        $this->get($index)->assertOk()->assertSee('Nguyễn Thử');
        $this->get($show)->assertOk()->assertSee('••••0001')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('activity_log', ['action' => 'labor_profile.viewed', 'subject_id' => $profile->id]);

        $person->consents()->sole()->withdraw(null, [Category::NationalId]);
        $this->get($show)->assertOk()->assertDontSee('••••0001');
        $person->consents()->sole()->withdraw();
        $this->get($show)->assertNotFound();
        $this->get($index)->assertDontSee('Nguyễn Thử')->assertSee('1 hồ sơ bị ẩn');

        $other   = Organization::where('is_system', true)->firstOrFail();
        $foreign = Person::create(['full_name' => 'Người tổ chức khác']);
        $consent = Consent::grant($foreign, $other, Purpose::LaborStatistics, Category::cases(), 'v1', 'P-02');
        PersonIdentifier::register($foreign, '999955550002');
        $this->get(route('backend.labor-profiles.show', $this->profile($foreign)))->assertNotFound();
        $this->post(route('backend.paper-consents.withdraw', $consent), ['reference' => 'YC'])->assertNotFound();
    }

    public function test_sensitive_fields_are_revealed_only_with_permission_and_reason(): void
    {
        $this->actingAs($staff = $this->staff());
        $this->submit();
        $profile = $this->profile(PersonIdentifier::findPersonByValue(self::NUMBER), ['ethnicity_code' => 'DT-XYZ']);
        $url     = route('backend.labor-profiles.reveal', $profile);

        $this->get(route('backend.labor-profiles.show', $profile))->assertDontSee('DT-XYZ')->assertSee('chưa được cấp quyền');
        $this->post($url, ['reason' => 'Đối soát số liệu kỳ'])->assertForbidden();

        $staff->givePermissionTo(PermissionEnum::LABOR_SENSITIVE_VIEW->value);
        $this->post($url, ['reason' => 'xem'])->assertSessionHasErrors();
        $this->post($url, ['reason' => 'Đối soát số liệu kỳ'])->assertOk()->assertSee('DT-XYZ')->assertSee('Không có đồng ý');
        $this->assertDatabaseHas('activity_log', ['action' => 'labor_profile.sensitive_viewed', 'subject_id' => $profile->id, 'purpose' => 'Đối soát số liệu kỳ']);
    }
}

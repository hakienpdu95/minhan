<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose as Purpose;
use App\Enums\DataCategory as Category;
use App\Enums\LegalBasis;
use App\Enums\PermissionEnum;
use App\Enums\ReportingPeriodStatus as Status;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\SensitiveLaborDataReader;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\ActivityLog\Actions\WriteActivityLogAction;
use RuntimeException;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class PrivacyAndPeriodApprovalTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $name): User
    {
        $user = User::where('email', "{$name}@demo.test")->firstOrFail();
        setPermissionsTeamId($user->organization_id);

        return $user;
    }

    private function person(array $categories, array $attributes = []): Person
    {
        $person = Person::create(['full_name' => 'Người thử nghiệm', ...$attributes]);
        $categories && $this->grant($person, $categories);

        return $person;
    }

    private function grant(Person $person, array $categories, mixed ...$more): Consent
    {
        return Consent::grant($person, Organization::firstOrFail(), Purpose::LaborStatistics, $categories, 'v1', 'PHIEU-1', ...$more);
    }

    private function period(string $code = 'TEST-B4'): ReportingPeriod
    {
        return ReportingPeriod::create(['code' => $code, 'name' => $code, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
    }

    private function profile(array $categories): LaborProfile
    {
        $person = $this->person($categories);
        PersonIdentifier::register($person, '999912340001');

        return LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period()->id, 'ethnicity_code' => 'X', 'is_disabled' => true]);
    }

    private function assertDenied(callable $action, string $exception = DomainException::class): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exception, $e, $e->getMessage());

            return;
        }
        $this->fail('Thao tác đáng lẽ phải bị chặn.');
    }

    public function test_writing_needs_a_live_consent_for_each_category(): void
    {
        $this->assertDenied(fn () => PersonIdentifier::register($this->person([]), '999912340002'));

        $person = $this->person([Category::NationalId, Category::LaborProfile]);
        PersonIdentifier::register($person, '999912340002');
        $keys = ['person_id' => $person->id, 'period_id' => $this->period()->id];

        $this->assertDenied(fn () => LaborProfile::create([...$keys, 'ethnicity_code' => 'X']));
        $this->assertDenied(fn () => LaborProfile::create([...$keys, 'is_disabled' => false]));
        LaborProfile::create([...$keys, 'birth_year' => 1990]);

        $expired = $this->person([]);
        $this->grant($expired, Category::cases(), expiresAt: now()->subMinute());
        $this->assertFalse($expired->allows(Category::LaborProfile, Purpose::LaborStatistics));
    }

    public function test_withdrawal_and_regrant(): void
    {
        $person = $this->person([]);
        $first  = $this->grant($person, Category::cases());
        $second = $this->grant($person, Category::cases());
        $this->assertNotNull($first->fresh()->withdrawn_at);

        $second->withdraw(null, [Category::Ethnicity]);
        $this->assertFalse($person->allows(Category::Ethnicity, Purpose::LaborStatistics));
        $this->assertTrue($person->allows(Category::Disability, Purpose::LaborStatistics));
        $second->withdraw();
        $this->assertFalse($person->allows(Category::Disability, Purpose::LaborStatistics));

        $statutory = $this->grant($person, [Category::LaborProfile], LegalBasis::Statutory);
        $this->assertDenied(fn () => $statutory->withdraw());
    }

    public function test_sensitive_fields_need_permission_reason_and_consent_and_are_logged(): void
    {
        $profile = $this->profile(Category::cases());
        $reader  = app(SensitiveLaborDataReader::class);
        $viewer  = $this->user('business_admin');
        $reason  = 'Đối soát số liệu HPI12';

        $this->assertDenied(fn () => $reader->read($profile, $viewer, $reason), AuthorizationException::class);
        $super = User::where('email', 'super-admin@system.local')->firstOrFail();
        $this->assertDenied(fn () => $reader->read($profile, $super, $reason), AuthorizationException::class);

        $viewer = $this->user('business_admin');
        $viewer->givePermissionTo(PermissionEnum::LABOR_SENSITIVE_VIEW->value);
        $this->assertDenied(fn () => $reader->read($profile, $viewer, 'xem'));

        $this->assertSame(['ethnicity_code' => 'X', 'is_disabled' => true], $reader->read($profile, $viewer, $reason));
        $this->assertDatabaseHas('activity_log', ['action' => 'labor_profile.sensitive_viewed', 'subject_id' => $profile->id, 'purpose' => $reason]);

        $profile->person->consents()->first()->withdraw(null, [Category::Ethnicity]);
        $this->assertSame(['is_disabled' => true], $reader->read($profile, $viewer, $reason));
        $this->assertDatabaseHas('activity_log', ['action' => 'consent.withdrawn', 'subject_id' => $profile->person->consents()->first()->id]);

        $this->app->bind(WriteActivityLogAction::class, fn () => throw new RuntimeException('log hỏng'));
        $this->assertDenied(fn () => $reader->read($profile, $viewer, $reason), RuntimeException::class);
    }

    public function test_only_period_roles_hold_new_permissions(): void
    {
        $this->assertTrue($this->user('business_admin')->can('reporting_period.submit'));
        $this->assertFalse($this->user('business_admin')->can('reporting_period.approve'));
        $this->assertTrue($this->user('regulator')->can('reporting_period.approve'));
        $this->assertFalse($this->user('regulator')->can('labor.sensitive_view'));
    }

    public function test_period_screen_runs_the_whole_workflow(): void
    {
        $submitter = $this->user('business_admin');
        $submitter->forceFill(['two_factor_confirmed_at' => now()])->save(); // vai trò này bắt buộc MFA
        $approver  = $this->user('regulator');
        $index     = route('backend.reporting-periods.index');

        $this->actingAs($this->user('individual'))->get($index)->assertForbidden();
        $this->actingAs($submitter)->get($index)->assertOk()->assertSee('Lập kỳ mới');
        $this->post(route('backend.reporting-periods.store'), ['code' => 'TEST-UI', 'name' => 'Kỳ UI', 'starts_on' => '2027-02-01', 'ends_on' => '2027-01-01'])
            ->assertSessionHasErrors('ends_on');
        $this->post(route('backend.reporting-periods.store'), ['code' => 'TEST-UI', 'name' => 'Kỳ UI', 'starts_on' => '2027-01-01', 'ends_on' => '2027-03-31'])
            ->assertSessionHasNoErrors();

        $period = ReportingPeriod::where('code', 'TEST-UI')->firstOrFail();
        $this->post(route('backend.reporting-periods.submit', $period))->assertSessionHasNoErrors();
        $this->post(route('backend.reporting-periods.approve', $period))->assertForbidden();

        $this->actingAs($approver)->get($index)->assertOk()->assertSee('Xét duyệt')->assertDontSee('Lập kỳ mới');
        $this->get(route('backend.reporting-periods.show', $period))->assertOk()->assertSee('Duyệt chốt');
        $this->actingAs($this->user('individual'))->get(route('backend.reporting-periods.show', $period))->assertForbidden();
        $this->actingAs($approver);
        $this->post(route('backend.reporting-periods.return', $period), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('backend.reporting-periods.return', $period), ['reason' => 'Thiếu số liệu'])->assertSessionHasNoErrors();

        $this->actingAs($submitter)->post(route('backend.reporting-periods.submit', $period));
        $this->actingAs($approver)->post(route('backend.reporting-periods.approve', $period))->assertSessionHasNoErrors();
        $this->assertSame(Status::Locked, $period->fresh()->status);
        $this->post(route('backend.reporting-periods.return', $period), ['reason' => 'Mở lại'])->assertSessionHasErrors();
    }

    public function test_people_manage_only_their_own_consents(): void
    {
        $user    = $this->user('individual');
        $person  = Person::firstOrCreate(['user_id' => $user->id], ['full_name' => $user->name]);
        $mine    = $this->grant($person, [Category::LaborProfile, Category::Ethnicity]);
        $foreign = $this->grant($this->person([]), Category::cases());

        $this->actingAs($user)->get(route('backend.my-consents.index'))->assertOk()->assertSee('Rút lại toàn bộ');
        $this->post(route('backend.my-consents.withdraw', $foreign))->assertNotFound();
        $this->assertNull($foreign->fresh()->withdrawn_at);

        $this->post(route('backend.my-consents.withdraw', $mine), ['category' => 'ethnicity'])->assertSessionHasNoErrors();
        $this->assertNull($mine->fresh()->withdrawn_at);
        $this->post(route('backend.my-consents.withdraw', $mine))->assertSessionHasNoErrors();
        $this->assertNotNull($mine->fresh()->withdrawn_at);
    }
}

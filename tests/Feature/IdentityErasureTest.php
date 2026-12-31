<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\LegalBasis;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Membership;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\IdentityEraser;
use App\Services\PaperConsentRecorder;
use App\Shared\Tenancy\Models\Organization;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Rút hết đồng ý và đủ ngày chờ thì mất họ tên, số định danh; mọi trường hợp khác không được đụng tới. */
class IdentityErasureTest extends TestCase
{
    use DatabaseTransactions;

    private int $next = 1;

    private array $organizations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organizations = Organization::limit(2)->get()->all();
        config(['identity.erase_after_withdrawal_days' => 30]);
    }

    private function grant(Person $person, int $organization = 0, ?CarbonInterface $expires = null, LegalBasis $basis = LegalBasis::Consent): Consent
    {
        $this->travel(1)->seconds();

        return Consent::grant($person, $this->organizations[$organization], ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'thu', 'P-XOA', $basis, $expires);
    }

    /** @return array{Person, Consent, string} */
    private function person(): array
    {
        $number  = sprintf('99997777%04d', $this->next++);
        $person  = Person::create(['full_name' => "Người rút {$number}"]);
        $consent = $this->grant($person);
        PersonIdentifier::register($person, $number);

        return [$person, $consent, $number];
    }

    private function run30(): void
    {
        $this->artisan('identity:erase-withdrawn')->assertSuccessful();
    }

    private function assertErased(bool $expected, Person $person, string $case = ''): void
    {
        $this->assertSame($expected, $person->fresh()->full_name === IdentityEraser::PLACEHOLDER, $case);
        $this->assertSame($expected ? 0 : 1, $person->identifiers()->count(), $case);
    }

    public function test_it_is_off_until_a_waiting_time_is_set(): void
    {
        $this->assertNull((require config_path('identity.php'))['erase_after_withdrawal_days']);
        [$person, $consent] = $this->person();
        $consent->withdraw();
        $this->travel(400)->days();

        foreach ([null, ''] as $off) {
            config(['identity.erase_after_withdrawal_days' => $off]);
            $this->artisan('identity:erase-withdrawn')->expectsOutputToContain('đang tắt')->assertSuccessful();
        }
        foreach (['0', '-1', 'abc', '1.5', false] as $wrong) {
            config(['identity.erase_after_withdrawal_days' => $wrong]);
            $this->artisan('identity:erase-withdrawn')->assertFailed();
        }
        config(['identity.erase_after_withdrawal_days' => null]);
        $this->artisan('identity:erase-withdrawn', ['--days' => 1])->assertFailed(); // không xóa thật bằng tham số
        $this->artisan('identity:erase-withdrawn', ['--dry-run' => true, '--days' => 30])->expectsOutputToContain('1 người sẽ bị xóa')->assertSuccessful();
        $this->assertErased(false, $person);
    }

    public function test_it_erases_the_identity_and_keeps_the_rest(): void
    {
        [$person, $consent, $number] = $this->person();
        $period  = ReportingPeriod::create(['code' => 'TEST-XOA', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'birth_year' => 1990]);
        DB::table('reporting_periods')->where('id', $period->id)->update(['status' => 'da_chot', 'locked_at' => now()]);
        $totals = DB::table('reporting_period_snapshot_values')->orderBy('id')->get()->toJson();
        $before = LaborProfile::findOrFail($profile->id)->getAttributes();
        $consent->withdraw(reference: 'YC-01');

        $this->travel(29)->days();
        $this->run30();
        $this->assertErased(false, $person, 'chưa đủ ngày');
        $this->travel(2)->days();
        $this->run30();
        $this->assertErased(true, $person);

        $this->assertNull(PersonIdentifier::findPersonByValue($number));
        $this->assertSame($before, LaborProfile::findOrFail($profile->id)->getAttributes());
        $this->assertSame($totals, DB::table('reporting_period_snapshot_values')->orderBy('id')->get()->toJson());
        $this->assertSame('P-XOA', $consent->fresh()->proof_reference);
        $log = DB::table('activity_log')->where(['module' => 'privacy', 'action' => 'identity.erased', 'subject_id' => $person->id])->get();
        $this->assertCount(1, $log);
        $this->assertStringNotContainsString($number, $log->toJson() . DB::table('activity_log_contexts')->where('log_id', $log[0]->id)->get()->toJson());
        $this->assertStringNotContainsString('Người rút', $log->toJson());

        $this->run30(); // chạy lại không ghi thêm
        $this->assertSame(1, DB::table('activity_log')->where(['action' => 'identity.erased', 'subject_id' => $person->id])->count());

        // Người đó đồng ý lại về sau: là một người mới trong hệ thống, không nối với hồ sơ cũ.
        $again = app(PaperConsentRecorder::class)->record($this->organizations[0], User::firstOrFail(), 'Tên Mới', $number, [DataCategory::NationalId], 'P-02', today());
        $this->assertNotSame($person->id, $again->person_id);
    }

    public function test_it_leaves_everyone_else_alone(): void
    {
        $skipped = 2 + app(IdentityEraser::class)->skippedCount(0); // người mẫu đã rút đồng ý nhưng còn tài khoản
        $cases = [
            'chưa rút'                        => fn () => null,
            'hết hạn chứ không rút'           => fn (Person $p, Consent $c) => $c->update(['expires_at' => now()->addDay()]),
            'chỉ rút một nhóm'                => fn (Person $p, Consent $c) => $c->withdraw(categories: [DataCategory::LaborProfile]),
            'thay phiếu, phiếu mới hết hạn'   => fn (Person $p) => $this->grant($p, 0, now()->addDay()),
            'còn phiếu ở tổ chức khác'        => fn (Person $p, Consent $c) => [$this->grant($p, 1), $c->withdraw()],
            'còn căn cứ theo luật'            => fn (Person $p, Consent $c) => [$this->grant($p, 1, null, LegalBasis::Statutory), $c->withdraw()],
            'rút rồi đồng ý lại'              => fn (Person $p, Consent $c) => [$c->withdraw(), $this->grant($p)],
            'rút, đồng ý lại, phiếu hết hạn'  => fn (Person $p, Consent $c) => [$c->withdraw(), $this->grant($p, 0, now()->addDay())],
            'đang thuộc một tổ chức'          => fn (Person $p, Consent $c) => [$c->withdraw(), Membership::create(['person_id' => $p->id, 'organization_id' => $this->organizations[0]->id, 'role_id' => Membership::value('role_id'), 'effective_from' => now(), 'status' => 'active'])],
            'có tài khoản'                    => fn (Person $p, Consent $c) => [$c->withdraw(), DB::table('persons')->where('id', $p->id)->update(['user_id' => $this->freshUser()->id])],
        ];
        foreach ($cases as $case => $prepare) {
            [$person, $consent] = $this->person();
            $prepare($person, $consent);
            $people[$case] = $person;
        }
        // Đối chứng: rút hết ở cả hai tổ chức, và rút phiếu đã thay phiếu cũ, thì đều phải bị xóa.
        [$both, $first] = $this->person();
        $second = $this->grant($both, 1);
        $first->withdraw();
        $second->withdraw();
        [$replaced] = $this->person();
        $this->grant($replaced)->withdraw();

        $this->travel(40)->days();
        $this->artisan('identity:erase-withdrawn')->expectsOutputToContain("Đã xóa danh tính 2 người, bỏ qua {$skipped} người")->assertSuccessful();
        foreach ($people as $case => $person) {
            $this->assertErased(false, $person, $case);
        }
        $this->assertErased(true, $both);
        $this->assertErased(true, $replaced);
    }

    public function test_the_last_withdrawal_decides_the_waiting_time(): void
    {
        [$person, $first] = $this->person();
        $second = $this->grant($person, 1);
        $first->withdraw();
        $this->travel(25)->days();
        $second->withdraw();
        $this->travel(10)->days();
        $this->run30();
        $this->assertErased(false, $person);
        $this->travel(25)->days();
        $this->run30();
        $this->assertErased(true, $person);
    }

    public function test_nothing_is_erased_when_the_log_fails(): void
    {
        [$person, $consent] = $this->person();
        $consent->withdraw();
        $this->travel(31)->days();
        $this->mock(\Modules\ActivityLog\Actions\WriteActivityLogAction::class)->shouldReceive('handle')->once()->andThrow(new \RuntimeException('Hỏng nhật ký'));
        $this->artisan('identity:erase-withdrawn')->assertFailed();
        $this->assertErased(false, $person);
    }

    private function freshUser(): User
    {
        return User::whereDoesntHave('person')->first() ?? User::factory()->create();
    }
}

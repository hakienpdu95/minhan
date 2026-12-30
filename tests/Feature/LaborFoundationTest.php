<?php

namespace Tests\Feature;

use App\Enums\ReportingPeriodStatus as Status;
use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\SensitiveDataAccess;
use Database\Seeders\LaborMockSeeder;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class LaborFoundationTest extends TestCase
{
    use DatabaseTransactions;

    private const FAKE = '999912345678';

    // Cấu trúc hợp lệ của số thật, nhưng số thứ tự 000000 nên không phải của ai.
    private const REAL_LOOKING = '025090000000';

    protected function setUp(): void
    {
        parent::setUp();
        // Ưu tiên khóa của ứng dụng: DB dev có thể đã có dữ liệu giả lập băm bằng khóa đó.
        config(['identity.hash_key' => config('identity.hash_key') ?: str_repeat('k', 64)]);
    }

    private function person(?string $number = self::FAKE): Person
    {
        $person = Person::create(['full_name' => 'Người thử nghiệm']);
        Consent::grant($person, Organization::firstOrFail(), ConsentPurpose::LaborStatistics, DataCategory::cases(), 'v1', 'PHIEU-1');
        $number && PersonIdentifier::register($person, $number);

        return $person;
    }

    private function period(string $code = 'TEST-2027'): ReportingPeriod
    {
        return ReportingPeriod::create(['code' => $code, 'name' => $code, 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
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

    private function twoUsers(): array
    {
        $users = User::limit(2)->get();
        $this->assertCount(2, $users);

        return $users->all();
    }

    public function test_person_can_exist_without_an_account(): void
    {
        $first = $this->person(null);
        $this->person(null);

        $this->assertNull($first->fresh()->user_id);
        $this->assertNull($first->fresh()->user);
    }

    public function test_identifier_is_encrypted_unique_and_hidden(): void
    {
        $person = $this->person();
        $row    = DB::table('person_identifiers')->where('person_id', $person->id)->first();

        $this->assertStringNotContainsString(self::FAKE, json_encode($row));
        $this->assertNotSame(hash('sha256', self::FAKE), $row->value_hash);

        $identifier = $person->identifiers()->first();
        $this->assertSame(self::FAKE, $identifier->value_encrypted);
        $this->assertSame('••••••••5678', $identifier->masked());
        $this->assertArrayNotHasKey('value_encrypted', $identifier->toArray());
        $this->assertArrayNotHasKey('value_hash', $identifier->toArray());
        $this->assertTrue(PersonIdentifier::findPersonByValue(self::FAKE)->is($person));

        $this->assertDenied(fn () => $this->person());
        $this->assertDenied(fn () => PersonIdentifier::register($person, '999900000099'));
        foreach (['99991234567', '9999123456789', '99991234567a', self::FAKE . "\n"] as $bad) {
            $this->assertDenied(fn () => $this->person($bad));
        }
    }

    public function test_missing_hash_key_fails_closed(): void
    {
        config(['identity.hash_key' => null]);
        $this->assertDenied(fn () => $this->person(), RuntimeException::class);
    }

    public function test_real_data_is_blocked_in_model_and_database(): void
    {
        $this->assertDenied(fn () => $this->person(self::REAL_LOOKING));

        $person = $this->person(null);
        $period = $this->period();
        $this->assertDenied(fn () => LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id]));

        $now = ['created_at' => now(), 'updated_at' => now()];
        $this->assertDenied(fn () => DB::table('labor_profiles')->insert(
            ['id' => Str::uuid(), 'person_id' => $person->id, 'period_id' => $period->id, 'is_synthetic' => 0, ...$now]), QueryException::class);
        $this->assertDenied(fn () => DB::table('person_identifiers')->insert(
            ['id' => Str::uuid(), 'person_id' => $person->id, 'value_encrypted' => 'x', 'value_hash' => 'x', 'is_synthetic' => 0, ...$now]), QueryException::class);
    }

    public function test_period_workflow_and_lock(): void
    {
        [$submitter, $approver] = $this->twoUsers();
        $period  = $this->period();
        $person  = $this->person();
        $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'birth_year' => 1990]);

        $this->assertDenied(fn () => $period->fresh()->approve($approver));
        $period->submit($submitter);
        $this->assertDenied(fn () => $profile->fresh()->update(['birth_year' => 1991]));
        $this->assertDenied(fn () => $period->fresh()->approve($submitter));

        $period->returnToDraft($approver, 'Cần bổ sung');
        $this->assertNull($period->submitted_by);
        $profile->fresh()->update(['birth_year' => 1991]);

        $period->submit($submitter);
        $period->approve($approver);
        $this->assertSame(Status::Locked, $period->status);
        $this->assertSame($approver->id, $period->approved_by);
        $this->assertNotNull($period->locked_at);

        $other = $this->period('TEST-2028');
        $this->assertDenied(fn () => $period->fresh()->update(['name' => 'x']));
        $this->assertDenied(fn () => $period->fresh()->returnToDraft($approver, 'x'));
        $this->assertDenied(fn () => $period->fresh()->forceFill(['status' => Status::Draft])->save());
        $this->assertDenied(fn () => $period->fresh()->delete());
        $this->assertDenied(fn () => $profile->fresh()->update(['birth_year' => 1992]));
        $this->assertDenied(fn () => $profile->fresh()->update(['period_id' => $other->id]));
        $this->assertDenied(fn () => $profile->fresh()->delete());
        $this->assertDenied(fn () => LaborProfile::create(['person_id' => $this->person('999900000098')->id, 'period_id' => $period->id]));
        $this->assertDenied(fn () => $person->fresh()->delete(), QueryException::class);
    }

    public function test_one_profile_per_person_per_period_and_field_rules(): void
    {
        $keys = ['person_id' => $this->person()->id, 'period_id' => $this->period()->id];

        $this->assertDenied(fn () => LaborProfile::create([...$keys, 'birth_year' => 2028]));
        $this->assertDenied(fn () => LaborProfile::create([...$keys, 'employment_status' => 'unemployed', 'formality' => 'informal']));

        $profile = LaborProfile::create([...$keys, 'ethnicity_code' => 'X', 'is_disabled' => true]);
        $this->assertArrayNotHasKey('ethnicity_code', $profile->toArray());
        $this->assertArrayNotHasKey('is_disabled', $profile->toArray());
        $this->assertTrue(SensitiveDataAccess::isSensitive('view', [$profile]));
        $this->assertDenied(fn () => LaborProfile::create($keys), QueryException::class);
    }

    public function test_mock_seeder_is_repeatable(): void
    {
        $this->seed(LaborMockSeeder::class);
        $before = [Person::count(), PersonIdentifier::count(), LaborProfile::count()];
        $this->seed(LaborMockSeeder::class);

        $this->assertSame($before, [Person::count(), PersonIdentifier::count(), LaborProfile::count()]);
        $this->assertSame(300, ReportingPeriod::where('code', 'MOCK-2027')->first()->laborProfiles()->whereHas('person', fn ($q) => $q->where('full_name', 'like', 'Người giả lập %'))->count());
    }
}

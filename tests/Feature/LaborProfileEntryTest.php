<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose as Purpose;
use App\Enums\DataCategory as Category;
use App\Enums\DataSourceType;
use App\Enums\EmploymentStatus;
use App\Enums\ImportBatchStatus;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Import\LaborProfileImporter;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class LaborProfileEntryTest extends TestCase
{
    use DatabaseTransactions;

    private User $staff;

    private ReportingPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $this->staff->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($this->staff->organization_id);
        $this->period = ReportingPeriod::create(['code' => 'TEST-B6', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
    }

    private function worker(string $number, array $categories, ?string $org = null): Person
    {
        $person = Person::create(['full_name' => 'Người nhập thử']);
        Consent::grant($person, Organization::findOrFail($org ?? $this->staff->organization_id), Purpose::LaborStatistics,
            [Category::NationalId, ...$categories], 'v1', 'P');
        PersonIdentifier::register($person, $number);

        return $person;
    }

    private function store(string $number, array $data = [])
    {
        return $this->actingAs($this->staff)->post(route('backend.labor-profiles.store'),
            ['national_id' => $number, 'period_id' => $this->period->id, 'birth_year' => 1990, ...$data]);
    }

    public function test_create_needs_permission_and_consent_for_own_organization(): void
    {
        $this->actingAs(User::where('email', 'regulator@demo.test')->firstOrFail())->get(route('backend.labor-profiles.create'))->assertForbidden();
        $this->actingAs($this->staff)->get(route('backend.labor-profiles.create', ['period' => $this->period->id]))->assertOk()->assertSee('name="period_id" value="' . $this->period->id . '"', false);

        $this->store('999966660009')->assertSessionHasErrors();
        $this->worker('999966660002', [Category::LaborProfile], Organization::where('is_system', true)->value('id'));
        $this->store('999966660002')->assertSessionHasErrors();

        $person = $this->worker('999966660001', [Category::LaborProfile]);
        $this->store('999966660001', ['is_disabled' => '1'])->assertSessionHasErrors();
        $this->assertSame(0, $person->laborProfiles()->count());
        $this->store('999966660001', ['employment_status' => 'unemployed', 'formality' => 'formal'])->assertSessionHasErrors();
        $this->store('999966660001', ['employment_status' => 'employed', 'formality' => 'formal'])->assertSessionHasNoErrors();
        $this->store('999966660001')->assertSessionHasErrors(); // đã có hồ sơ trong kỳ

        $profile = $person->laborProfiles()->sole();
        $this->assertDatabaseHas('activity_log', ['action' => 'labor_profile.created', 'subject_id' => $profile->id]);
    }

    public function test_nothing_is_saved_or_shown_when_the_log_cannot_be_written(): void
    {
        $person = $this->worker('999966660001', [Category::LaborProfile]);
        $this->withBrokenLog(fn () => $this->store('999966660001'));
        $this->assertSame(0, $person->laborProfiles()->count());

        $this->store('999966660001')->assertRedirect()->assertSessionHasNoErrors();
        $profile = $person->laborProfiles()->sole();
        $this->withBrokenLog(fn () => $this->put(route('backend.labor-profiles.update', $profile), ['birth_year' => 1980]));
        $this->assertSame(1990, $profile->refresh()->birth_year);
        $this->withBrokenLog(fn () => $this->get(route('backend.labor-profiles.show', $profile)));
    }

    public function test_edit_never_shows_or_silently_changes_disability(): void
    {
        $person = $this->worker('999966660001', [Category::LaborProfile, Category::Disability]);
        $this->store('999966660001', ['is_disabled' => '1'])->assertSessionHasNoErrors();
        $profile = $person->laborProfiles()->sole();
        $url     = route('backend.labor-profiles.update', $profile);

        $this->get(route('backend.labor-profiles.edit', $profile))->assertOk()
            ->assertSee('Giữ nguyên giá trị đang lưu')->assertDontSee('value="1" selected', false);
        $this->put($url, ['birth_year' => 1991, 'is_disabled' => 'keep'])->assertSessionHasNoErrors();
        $this->assertSame([1991, true], [$profile->refresh()->birth_year, $profile->is_disabled]);

        // Rút đồng ý: xóa thì được, ghi mới thì không.
        $person->consents()->sole()->withdraw(null, [Category::Disability]);
        $this->put($url, ['is_disabled' => '0'])->assertSessionHasErrors();
        $this->put($url, ['is_disabled' => 'unknown'])->assertSessionHasNoErrors();
        $this->assertNull($profile->refresh()->is_disabled);

        $this->period->submit($this->staff);
        $this->put($url, ['birth_year' => 1980])->assertSessionHasErrors();
        $this->get(route('backend.labor-profiles.edit', $profile))->assertForbidden();
    }

    public function test_csv_import(): void
    {
        $this->worker('999966660001', [Category::LaborProfile]);
        $this->worker('999966660002', [Category::LaborProfile, Category::Disability]);
        $org    = Organization::findOrFail($this->staff->organization_id);
        $source = DataSource::create(['code' => 'TEST-LP', 'name' => 'T', 'source_type' => DataSourceType::Mock]);
        $file   = tempnam(sys_get_temp_dir(), 'lp');
        $import = function (array $lines, ?DataSource $from = null) use ($org, $source, $file) {
            file_put_contents($file, implode("\n", [implode(',', LaborProfileImporter::COLUMNS), ...array_map(fn ($line) => substr_count($line, ',') < 7 ? $line . ',,' : $line, $lines)]));

            return app(LaborProfileImporter::class)->import($org, $from ?? $source, $this->period, $file, now(), $this->staff);
        };
        $counts = fn ($b) => [$b->rows_created, $b->rows_updated, $b->rows_duplicate, $b->rows_error];

        try {
            $batch = $import([
                '999966660001,1990,employed,formal,0,',
                '999966660002,1985,employed,informal,,1',
                '999966660002,1986,,,,',          // trùng người
                '999966660003,1990,,,,',          // chưa có đồng ý
                '001099000001,1990,,,,',          // số thật
                '66660001,1990,,,,',              // thiếu số
            ]);
            $this->assertSame([2, 0, 0, 4], $counts($batch));
            $this->assertStringNotContainsString('999966660003', json_encode($batch->errors));

            $this->assertSame([0, 1, 1, 0], $counts($batch = $import(['999966660001,1990,,,,', '999966660002,,unemployed,,,'])));
            $this->assertSame(ImportBatchStatus::Completed, $batch->status);
            $profile = LaborProfile::where('period_id', $this->period->id)->where('birth_year', 1985)->sole();
            $this->assertSame([EmploymentStatus::Unemployed, null, true], [$profile->employment_status, $profile->formality, $profile->is_disabled]);

            $ward = \App\Models\Ward::where('province_code', '25')->value('ward_code');
            $this->assertSame([0, 1, 0, 1], $counts($import(["999966660001,,,,,,2152,{$ward}", '999966660002,,,,,,2152x,'])));
            $this->assertSame([0, 1, 0, 0], $counts($import(['999966660001,,inactive,,,'])));
            $this->assertSame([null, $ward], [($p = LaborProfile::where('ward_code', $ward)->where('period_id', $this->period->id)->sole())->job_category_id, $p->ward_code]);
            $this->assertSame([0, 0, 0, 1], $counts($import(['999966660001,1990,,,,1']))); // chưa đồng ý khuyết tật
            $other = DataSource::create(['code' => 'TEST-LP2', 'name' => 'T', 'source_type' => DataSourceType::Mock]);
            $this->assertSame([0, 0, 0, 1], $counts($import(['999966660001,1977,,,,'], $other)));
        } finally {
            unlink($file);
        }
    }
}

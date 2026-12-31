<?php

namespace Tests\Feature;

use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\Indicator;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\PeriodReport;
use App\Services\TrainingOrderWriter;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Kỳ đã chốt bị khóa ngay ở CSDL, và báo cáo của kỳ đó không đổi. Chạy trên DB dev, chỉ rollback bằng transaction. */
class ClosedPeriodLockTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private RecruitmentDemand $demand;

    private TrainingOffering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = ReportingPeriod::create(['code' => 'TEST-KHOA', 'name' => 'T', 'starts_on' => '2085-01-01', 'ends_on' => '2085-12-31'])->refresh();
        $org    = Organization::where('slug', 'demo')->firstOrFail();
        $school = Organization::create(['name' => 'Trường khóa kỳ', 'slug' => 'test-khoa-ky', 'status' => 'active']);
        $job    = JobCategory::where('code', '7421')->value('id');
        $base   = ['period_id' => $this->period->id, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')];
        $person = Person::create(['full_name' => 'T']);
        Consent::grant($person, $org, \App\Enums\ConsentPurpose::LaborStatistics, [\App\Enums\DataCategory::NationalId, \App\Enums\DataCategory::LaborProfile], 'v1', 'P');
        PersonIdentifier::register($person, '999966660001');
        $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'employment_status' => 'employed']));
        $this->demand = RecruitmentDemand::create([...$base, 'organization_id' => $org->id, 'job_category_id' => $job, 'quantity' => 20, 'ward_code' => Ward::where('province_code', '25')->where('is_active', true)->value('ward_code')]);
        $this->demand->competencies()->attach(Competency::where('code', 'like', 'PT-%')->value('id'), ['min_level' => 2]);
        $this->demand->confirm($this->user('regulator'));
        $this->offering = TrainingOffering::create([...$base, 'organization_id' => $school->id, 'job_category_id' => $job, 'enrollment_quota' => 30, 'academic_major_id' => AcademicMajor::where('code', '520225')->where('education_level', 'college')->value('id')]);
        $this->offering->confirm($this->user('regulator'));
        TrainingEquipment::create([...$base, 'organization_id' => $school->id, 'name' => 'Máy', 'quantity' => 2]);
        DB::table('indicator_values')->insert([...$base, 'id' => (string) Str::uuid7(), 'indicator_id' => Indicator::value('id'), 'province_code' => '25', 'dimension_type' => 'total', 'numerator' => 1, 'denominator' => 2]);
    }

    private function user(string $name): User
    {
        $user = User::where('email', "{$name}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    private function lock(): void
    {
        $this->period->submit($this->user('business_admin'));
        $this->period->approve($this->user('regulator'));
    }

    /** @return array<string, \Illuminate\Database\Query\Builder> */
    private function rows(): array
    {
        $rows      = array_map(fn ($table) => DB::table($table)->where('period_id', $this->period->id), array_combine($t = ['labor_profiles', 'recruitment_demands', 'training_offerings', 'training_equipment', 'indicator_values', 'reporting_period_snapshots'], $t));
        $snapshots = DB::table('reporting_period_snapshots')->where('period_id', $this->period->id)->select('id');

        return $rows + [
            'recruitment_demand_competencies'  => DB::table('recruitment_demand_competencies')->where('demand_id', $this->demand->id),
            'reporting_period_snapshot_values' => DB::table('reporting_period_snapshot_values')->whereIn('snapshot_id', $snapshots),
            'reporting_periods'                => DB::table('reporting_periods')->where('id', $this->period->id),
        ];
    }

    private function blocked(callable $write, string $what): void
    {
        try {
            $write();
        } catch (QueryException $e) {
            $this->assertStringContainsString('da chot', $e->getMessage(), $what);

            return;
        }
        $this->fail("CSDL không chặn: {$what}");
    }

    public function test_raw_sql_cannot_change_a_closed_period(): void
    {
        // Còn nháp thì vẫn ghi được.
        $this->assertSame(1, DB::table('labor_profiles')->where('period_id', $this->period->id)->update(['updated_at' => now()->addMinute()]));
        $this->lock();

        foreach ($this->rows() as $table => $query) {
            $this->assertTrue((clone $query)->exists(), $table);
            $this->blocked(fn () => (clone $query)->update(['updated_at' => now()->addHour()]), "sửa {$table}");
            $this->blocked(fn () => (clone $query)->delete(), "xóa {$table}");
            if ($table !== 'reporting_periods') {
                $row = (array) (clone $query)->first();
                $this->blocked(fn () => DB::table($table)->insert([...$row, ...(isset($row['id']) ? ['id' => (string) Str::uuid7()] : [])]), "thêm {$table}");
            }
        }
        $this->blocked(fn () => DB::table('reporting_periods')->where('id', $this->period->id)->update(['status' => 'nhap']), 'mở lại kỳ');

        // Không chuyển được dòng của kỳ nháp vào kỳ đã chốt.
        $draft = ReportingPeriod::create(['code' => 'TEST-KHOA2', 'name' => 'T', 'starts_on' => '2086-01-01', 'ends_on' => '2086-12-31']);
        $moved = TrainingEquipment::create(['period_id' => $draft->id, 'data_source_id' => $this->offering->data_source_id, 'organization_id' => $this->offering->organization_id, 'name' => 'Máy khác', 'quantity' => 1]);
        $this->blocked(fn () => DB::table('training_equipment')->where('id', $moved->id)->update(['period_id' => $this->period->id]), 'chuyển dòng vào kỳ đã chốt');
    }

    public function test_orders_after_closing_do_not_change_the_report(): void
    {
        $writer = app(TrainingOrderWriter::class);
        $writer->place($this->demand, $this->offering->id, 7, null, null, $this->user('org_manager'));
        $this->lock();
        $report = fn () => app(PeriodReport::class)->sections($this->period->fresh());
        $before = $report();
        $this->assertContains(['Doanh nghiệp đã đặt hàng đào tạo', 7], $before[0]['rows']);
        $this->assertContains(['Cơ sở đào tạo đã nhận', 0], $before[0]['rows']);

        // Đơn vẫn chạy tiếp sau khi chốt.
        $order = \App\Models\TrainingOrder::where('period_id', $this->period->id)->sole();
        $writer->accept($order, null, $this->user('training_center'));
        $writer->complete($order, 6, $this->user('training_center'));
        $writer->place($this->demand, $this->offering->id, 5, null, null, $this->user('org_manager'));
        $this->assertSame($before, $report());
        $this->assertStringContainsString('12</span>', $this->actingAs($this->user('regulator'))->get(route('backend.executive-dashboard.index', ['period' => $this->period->id]))->assertOk()->getContent());
    }

    public function test_times_are_vietnamese_and_dates_do_not_slip(): void
    {
        $this->assertSame('+07:00', now()->format('P'));
        $this->assertSame('2085-01-01', $this->period->toArray()['starts_on']);
        $this->assertStringStartsWith(now()->format('Y-m-d H:'), $this->period->getRawOriginal('created_at'));
        $this->actingAs($this->user('business_admin'))->post(route('backend.reporting-periods.store'), ['code' => 'MOCK-GIA', 'name' => 'T', 'starts_on' => '2087-01-01', 'ends_on' => '2087-12-31'])->assertSessionHasErrors('code');
    }
}

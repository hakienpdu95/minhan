<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\Indicator;
use App\Models\IndicatorValue;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Services\IndicatorBoard;
use App\Services\PeriodReport;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\Models\Organization;
use App\Support\IndicatorFormulas;
use App\Support\SamplePeriods;
use App\Support\SmallCellGuard;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Năm chỉ số thị trường lao động, lưu lúc chốt kỳ, phê duyệt công thức. HPI14, HPI31 và đơn đào tạo: CompetencyIndicatorTest. */
class IndicatorTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private Organization $org;

    private int $next = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = ReportingPeriod::create(['code' => 'MOCK-TEST-CS', 'name' => 'Kỳ thử chỉ số', 'starts_on' => '2031-01-01', 'ends_on' => '2031-12-31']);
        $this->org    = Organization::where('slug', 'demo')->firstOrFail();
    }

    private function user(string $role): User
    {
        return tap(User::where('email', "{$role}@demo.test")->firstOrFail(), fn ($user) => $user->forceFill(['two_factor_confirmed_at' => now()])->save());
    }

    /** @return list<Person> */
    private function people(int $count, array $data, bool $confirmed = true): array
    {
        return array_map(function () use ($data, $confirmed) {
            $person = Person::create(['full_name' => 'T']);
            Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
            PersonIdentifier::register($person, sprintf('99997777%04d', ++$this->next));
            $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, ...$data]);
            $confirmed && $this->confirmed($profile);

            return $person;
        }, range(1, $count));
    }

    private function demand(int $quantity, bool $confirmed): void
    {
        $demand = RecruitmentDemand::create(['organization_id' => $this->org->id, 'job_category_id' => JobCategory::where('level_depth', 4)->where('code', 'like', $confirmed ? '25%' : '52%')->value('id'), 'ward_code' => Ward::where('province_code', '25')->where('is_active', true)->value('ward_code'), 'period_id' => $this->period->id,
            'quantity' => $quantity, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        $confirmed && $demand->confirm($this->user('regulator'));
    }

    private function board(): array
    {
        return collect(app(IndicatorBoard::class)->system($this->period->refresh()))->keyBy(fn ($item) => $item['name'] === 'Hoàn thành đơn đào tạo nâng cao' ? 'NANG-CAO' : $item['code'])->all();
    }

    private function lock(): void
    {
        $this->period->submit($this->user('business_admin'));
        $this->period->approve($this->user('regulator'));
    }

    /** 40 người trong lực lượng lao động, 20 người ngoài, 7 hồ sơ chưa xác nhận. */
    private function sample(): void
    {
        $this->people(12, ['employment_status' => 'employed', 'qualification_level' => 'college', 'digital_skill_level' => 'basic']);
        $this->people(8, ['employment_status' => 'employed', 'qualification_level' => 'trained_uncertified', 'digital_skill_level' => 'none']);
        $this->people(10, ['employment_status' => 'unemployed', 'qualification_level' => 'untrained', 'digital_skill_level' => 'advanced']);
        $this->people(10, ['employment_status' => 'employed']);
        $this->people(20, ['employment_status' => 'inactive', 'qualification_level' => 'bachelor', 'digital_skill_level' => 'basic']);
        $this->people(7, ['employment_status' => 'employed', 'qualification_level' => 'untrained'], false);
        $this->demand(25, true);
        $this->demand(100, false);
    }

    public function test_labor_force_is_the_denominator_and_matches_the_supply_page(): void
    {
        $this->sample();
        // Người đã gộp có hai hồ sơ trong kỳ chỉ tính một lần.
        [$main, $twin] = $this->people(2, ['employment_status' => 'employed', 'qualification_level' => 'college', 'digital_skill_level' => 'basic']);
        DB::table('persons')->where('id', $twin->id)->update(['merged_into_person_id' => $main->id]);

        $check = function () {
            $board  = $this->board();
            $figure = fn (string $code) => [$board[$code]['numerator'], $board[$code]['denominator'], $board[$code]['value'], $board[$code]['covered'], $board[$code]['population']];
            $this->assertSame([21, 31, 67.7, 31, 41], $figure('HPI06'));
            $this->assertSame([13, 31, 41.9, 31, 41], $figure('HPI07'));
            $this->assertSame([23, 31, 74.2, 31, 41], $figure('HPI09'));
            $this->assertSame([10, 41, 24.4, 61, 61], $figure('HPI23'));
            $report = app(SupplyDemandReport::class)->forPeriod($this->period, null);
            $this->assertSame([67.7, 41.9, 74.2, 24.4], [$report['trained_rate'], $report['certified_rate'], $report['digital_rate'], $report['rate']]);

            return $board;
        };
        $this->assertSame([true, 'tracking'], [$check()['HPI06']['sample'], $check()['HPI06']['status']]);
        $this->actingAs($this->user('regulator'))->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk()->assertSee('Qua đào tạo 67,7%')->assertSee('trong lực lượng lao động đã khai');
        $this->get(route('backend.indicators.index', ['period' => $this->period->id]))->assertOk()->assertSee('67,7%')->assertSee('31/41 người đã khai trình độ, 10 chưa khai')->assertSee('Số theo dõi')->assertSee('Toàn hệ thống');
        $this->lock();
        $check();

        // Số lưu cố định: hồ sơ đổi sau khi chốt không làm đổi chỉ số.
        $stored = IndicatorValue::where('period_id', $this->period->id)->where('indicator_id', Indicator::where('code', 'HPI06')->value('id'))->sole();
        $this->assertSame(['21.0000', '31.0000', 31, 41, '67.7419'], [$stored->numerator, $stored->denominator, $stored->covered_count, $stored->population_count, $stored->result]);
    }

    public function test_balance_only_counts_confirmed_demand_and_survives_no_job_seekers(): void
    {
        $this->demand(25, true);
        $this->demand(100, false);
        $this->people(6, ['employment_status' => 'employed']);
        $item = $this->board()['HPI25'];
        $this->assertSame(['empty', null], [$item['state'], $item['value']]);
        $this->assertStringContainsString('100 chỗ dự kiến chưa xác nhận', implode(' ', $item['notes']));
        $this->actingAs($this->user('regulator'))->get(route('backend.indicators.index', ['period' => $this->period->id]))->assertOk()->assertSee('N/A, chưa có số để chia')->assertSee('trên 1 là thiếu người');

        $this->people(10, ['employment_status' => 'unemployed']);
        $item = $this->board()['HPI25'];
        $this->assertSame([25, 10, 2.5, 20.0], [$item['numerator'], $item['denominator'], $item['value'], $item['coverage']]);
        $this->assertStringContainsString('Độ phủ dưới 50%', implode(' ', $item['notes']));
    }

    public function test_small_groups_hide_rates(): void
    {
        $this->people(20, ['employment_status' => 'employed', 'qualification_level' => 'college', 'digital_skill_level' => 'basic']);
        $this->people(10, ['employment_status' => 'unemployed', 'qualification_level' => 'untrained', 'digital_skill_level' => 'none']);
        $this->people(10, ['employment_status' => 'inactive', 'qualification_level' => 'untrained', 'digital_skill_level' => 'none']);
        $this->assertSame([66.7, 66.7], [$this->board()['HPI06']['value'], $this->board()['HPI09']['value']]);

        // Bảng trình độ chỉ gồm lực lượng lao động, nên không trừ ra được nhóm ngoài lực lượng lao động.
        $profile = app(SupplyDemandReport::class)->forPeriod($this->period, null)['profile'];
        $this->assertSame([30, 30], [array_sum($profile['qualification']), array_sum($profile['digital'])]);

        // Hai người trong lực lượng lao động chưa khai: hiện độ phủ là lộ đúng hai người đó.
        $this->people(2, ['employment_status' => 'employed']);
        foreach (['HPI06', 'HPI07', 'HPI09'] as $code) {
            $item = $this->board()[$code];
            $this->assertSame(['hidden', null, null, null, null], [$item['state'], $item['value'], $item['numerator'], $item['covered'], $item['coverage']]);
        }
    }

    public function test_closing_stores_tracking_then_approved_values(): void
    {
        $this->sample();
        $this->actingAs($this->user('business_admin'))->post(route('backend.indicators.approve', Indicator::where('code', 'HPI06')->value('id')), ['approval_ref' => 'QĐ 1'])->assertForbidden();
        $this->actingAs($approver = $this->user('regulator'));
        $hpi6 = Indicator::where('code', 'HPI06')->firstOrFail();
        $this->post(route('backend.indicators.approve', $hpi6), ['approval_ref' => ' '])->assertSessionHasErrors('approval_ref');
        $this->post(route('backend.indicators.approve', $hpi6), ['approval_ref' => 'QĐ 15 ngày 02/01/2031'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('activity_log', ['action' => 'indicator.formula_approved', 'subject_id' => $hpi6->id]);
        $this->post(route('backend.indicators.approve', Indicator::where('code', 'HPI01')->value('id')), ['approval_ref' => 'QĐ 1'])->assertSessionHasErrors();

        $this->lock();
        $board = $this->board();
        $this->assertSame(['approved', 'QĐ 15 ngày 02/01/2031', 'tracking', null], [$board['HPI06']['status'], $board['HPI06']['approval_ref'], $board['HPI07']['status'], $board['HPI07']['approval_ref']]);
        $values = IndicatorValue::with('indicator')->where('period_id', $this->period->id)->where('dimension_type', 'total')->get()->keyBy('indicator.code');
        $this->assertSame([$approver->id, null], [$values['HPI06']->approved_by, $values['HPI07']->approved_by]);
        $this->assertNotNull($values['HPI07']->covered_count);

        // Báo cáo chính thức chỉ lấy chỉ số đã phê duyệt; trang Chỉ số hiện cả số theo dõi kèm nhãn.
        $section = collect(app(PeriodReport::class)->sections($this->period))->firstWhere('sheet', 'Chỉ số');
        $this->assertSame([['Lao động qua đào tạo (HPI06)', 66.7, '%', 75.0, 'Số mẫu', 'QĐ 15 ngày 02/01/2031']], $section['rows']);
        $this->get(route('backend.indicators.index', ['period' => $this->period->id]))->assertOk()->assertSee('Đã phê duyệt')->assertSee('Công thức chưa phê duyệt chính thức')->assertSee('Số mẫu');

        // Duyệt sau khi chốt không đổi trạng thái của kỳ đã chốt.
        $this->post(route('backend.indicators.approve', Indicator::where('code', 'HPI07')->value('id')), ['approval_ref' => 'QĐ 16'])->assertSessionHasNoErrors();
        $this->assertSame('tracking', $this->board()['HPI07']['status']);

        // Đã có giá trị theo công thức được duyệt thì không đổi công thức nữa.
        $this->expectException(DomainException::class);
        $hpi6->fresh()->forceFill(['numerator_definition' => 'khác'])->save();
    }

    public function test_approval_lapses_when_the_running_formula_differs(): void
    {
        $indicator = Indicator::where('code', 'HPI23')->firstOrFail();
        $formula   = IndicatorFormulas::find('HPI23');
        $indicator->approveFormula(\App\Enums\IndicatorCalculation::Ratio, $this->user('regulator'), 'QĐ', 'Công thức khác', $formula['denominator'], '100');
        $this->assertFalse($indicator->fresh()->isApproved());
        $indicator->approveFormula(\App\Enums\IndicatorCalculation::Ratio, $this->user('regulator'), 'QĐ', $formula['numerator'], $formula['denominator'], '100');
        $this->assertTrue($indicator->fresh()->isApproved());
    }

    public function test_database_rejects_inconsistent_status_and_coverage(): void
    {
        $this->sample();
        $this->lock();
        $row = DB::table('indicator_values')->where('period_id', $this->period->id)->where('dimension_type', 'total');
        foreach ([['formula_status' => 'approved'], ['approval_ref' => 'QĐ'], ['formula_status' => 'khac'], ['covered_count' => null], ['covered_count' => 999999]] as $change) {
            try {
                SamplePeriods::unlocked(fn () => DB::transaction(fn () => (clone $row)->limit(1)->update($change)));
                $this->fail('Không bị chặn: ' . json_encode($change));
            } catch (QueryException $e) {
                $this->assertStringContainsString('indicator_values_', $e->getMessage());
            }
        }
        $this->expectException(DomainException::class);
        IndicatorValue::where('period_id', $this->period->id)->first()->forceFill(['formula_status' => 'approved'])->save();
    }

    public function test_periods_closed_before_are_not_back_filled(): void
    {
        $this->sample();
        $this->lock();
        SamplePeriods::unlocked(function () {
            DB::table('indicator_values')->where('period_id', $this->period->id)->delete();
            foreach (['qualification', 'digital'] as $name) { // kỳ cũ lưu hai bảng này trên mọi hồ sơ, dưới tên không có lf_
                DB::table('reporting_period_snapshot_values')->where('dimension', "lf_{$name}")->whereIn('snapshot_id', DB::table('reporting_period_snapshots')->where('period_id', $this->period->id)->select('id'))->update(['dimension' => $name]);
            }
        });
        $this->assertSame(['missing'], array_values(array_unique(array_column($this->board(), 'state'))));
        $this->assertNull(app(SupplyDemandReport::class)->forPeriod($this->period, null)['trained_rate']);
        $this->actingAs($this->user('regulator'))->get(route('backend.indicators.index', ['period' => $this->period->id]))->assertOk()->assertSee('Chưa lưu đủ chi tiết để tính');
        $this->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk()->assertSee('chưa lưu đủ chi tiết để tính');
        $this->get(route('backend.executive-dashboard.index', ['period' => $this->period->id]))->assertOk()->assertSee('Kỳ này chưa lưu đủ chi tiết để tính');
        $section = collect(app(PeriodReport::class)->sections($this->period))->firstWhere('sheet', 'Chỉ số');
        $this->assertSame([[], 'Kỳ này chốt trước khi có phần chỉ số: chưa lưu đủ chi tiết để tính.'], [$section['rows'], $section['note']]);
    }

    public function test_hidden_rows_cannot_be_rebuilt_from_the_total(): void
    {
        $guard = fn (array $rows) => SmallCellGuard::protectRows(array_map(fn ($row) => ['a' => $row[0], 'b' => $row[1]], $rows), 5);
        $this->assertSame(['total' => true, 'rows' => ['x', 'y']], $guard(['x' => [10, 0], 'y' => [6, 7]]));
        // Một dòng nhỏ: ẩn thêm dòng nhỏ nhất còn lại.
        $this->assertSame(['z'], $guard(['x' => [10, 3], 'y' => [6, 7], 'z' => [20, 20]])['rows']);
        // Hai dòng nhỏ gộp lại vẫn dưới 5 ở một ô: phải ẩn thêm.
        $this->assertSame([], $guard(['x' => [10, 1], 'y' => [10, 2], 'z' => [20, 20]])['rows']);
        $this->assertSame(['w'], $guard(['x' => [10, 1], 'y' => [10, 2], 'z' => [20, 20], 'w' => [50, 50]])['rows']);
        // Tổng tự nó có ô nhỏ thì ẩn hết.
        $this->assertSame(['total' => false, 'rows' => []], $guard(['x' => [10, 1], 'y' => [10, 2]]));
        $this->assertSame(['total' => false, 'rows' => []], $guard([]));
    }

    public function test_who_sees_the_page(): void
    {
        $url = route('backend.indicators.index', ['period' => $this->period->id]);
        $this->get($url)->assertRedirect();
        foreach (['individual', 'training_center', 'assessor'] as $role) {
            $this->actingAs($this->user($role))->get($url)->assertForbidden();
        }
        $this->actingAs($this->user('regulator'))->get($url)->assertOk()->assertSee('Toàn hệ thống')->assertDontSee('Toàn đơn vị')->assertSee('Phê duyệt công thức');
        $this->actingAs($this->user('business_admin'))->get($url)->assertOk()->assertSee('Toàn đơn vị')->assertDontSee('Toàn hệ thống')->assertDontSee('Phê duyệt công thức');
    }
}

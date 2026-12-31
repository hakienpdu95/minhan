<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Services\IndicatorBoard;
use App\Services\PeriodChecklist;
use App\Services\PeriodOverview;
use App\Services\SupplyDemandReport;
use App\Services\TrainingOrderWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Support\ConfirmationTally;
use App\Support\OpenPeriodEstimate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Models\JobCategory;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Kỳ chưa chốt: người ngoài đơn vị thấy số người làm tròn đến 5; đơn vị và kỳ đã chốt thấy số đúng. */
class OpenPeriodEstimateTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private ReportingPeriod $period;

    private int $next = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $default = (require config_path('reporting.php'))['open_period_rounding'];
        $this->assertSame(5, $default); // TestCase tắt làm tròn cho các test khác; ở đây dùng đúng cấu hình thật
        config(['reporting.open_period_rounding' => $default]);
        $this->period = $this->period('TEST-LAM-TRON', 2045);
    }

    private function people(int $count, string $status, bool $confirmed = true): void
    {
        foreach (range(1, $count) as $_) {
            $person = Person::create(['full_name' => 'T']);
            Consent::grant($person, $this->org(), ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
            PersonIdentifier::register($person, sprintf('99993377%04d', ++$this->next));
            $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'employment_status' => $status, 'ward_code' => '04792',
                'job_category_id' => $this->job(), 'qualification_level' => $this->next % 2 ? 'college' : 'untrained']);
            $confirmed && $this->confirmed($profile);
        }
    }

    private function job(): string
    {
        return JobCategory::where('code', '2511')->value('id');
    }

    private function demand(int $quantity): RecruitmentDemand
    {
        $demand = RecruitmentDemand::create(['organization_id' => $this->org()->id, 'job_category_id' => $this->job(), 'ward_code' => Ward::where('ward_code', '04792')->value('ward_code'), 'period_id' => $this->period->id,
            'quantity' => $quantity, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        $demand->confirm($this->demo('regulator'));

        return $demand;
    }

    private function report(?Organization $org = null): array
    {
        return app(SupplyDemandReport::class)->forPeriod($this->period->fresh(), $org?->id);
    }

    public function test_rounding_keeps_hidden_cells_hidden_and_uses_the_nearest_step(): void
    {
        $this->assertSame([0, 5, 5, 10, 10, 280, 470, 190, null], array_map(OpenPeriodEstimate::round(...), [0, 5, 7, 8, 12, 279, 471, 192, null]));
        $this->assertSame('≈ Ước tính, làm tròn đến 5', OpenPeriodEstimate::label());
    }

    public function test_outsiders_see_rounded_people_and_the_unit_sees_exact_numbers(): void
    {
        $this->people(23, 'employed');
        $this->people(13, 'unemployed');
        $this->people(8, 'unemployed', confirmed: false);
        $this->demand(41);

        $all = $this->report();
        $this->assertTrue($all['estimate']);
        $this->assertSame([35, 45, 25, 15, 41], [$all['total'], $all['entered'], $all['status']['employed'], $all['status']['unemployed'], $all['demand']]);
        $this->assertSame(37.5, $all['rate']); // 15/40, tính lại từ số đã làm tròn
        $this->assertSame([25, 15, 41, 26], [$all['jobs'][0]['employed'], $all['jobs'][0]['unemployed'], $all['jobs'][0]['demand'], $all['jobs'][0]['gap']]);
        foreach ([$all['matches'], $all['wards']] as $rows) {
            $this->assertSame([15, 26], [$rows[0]['unemployed'], $rows[0]['gap']]);
        }
        foreach ([...$all['profile'], $all['formality'], ...array_filter($all['shares'])] as $group) {
            foreach ($group ?? [] as $n) {
                $this->assertTrue($n === null || $n % 5 === 0, (string) $n);
            }
        }

        $mine = $this->report($this->org());
        $this->assertSame([false, 36, 23, 13, 28], [$mine['estimate'], $mine['total'], $mine['status']['employed'], $mine['status']['unemployed'], $mine['jobs'][0]['gap']]);

        // Câu báo lỗi khi đặt đơn dùng cùng con số đã làm tròn, không để dò ra số thật.
        $this->assertSame(26, app(TrainingOrderWriter::class)->shortages($this->period->fresh())['2511']);
        $this->assertSame('≈ 35', collect(app(PeriodOverview::class)->rows($this->demo('regulator')))->firstWhere('code', $this->period->code)['few']);

        // Một hồ sơ được xác nhận thêm không làm số đổi.
        $this->people(1, 'employed');
        $this->assertSame([35, 25], [$this->report()['total'], $this->report()['status']['employed']]);
    }

    public function test_pages_carry_the_label_and_the_waiting_count(): void
    {
        $this->people(23, 'employed');
        $this->people(13, 'unemployed');
        $this->people(8, 'unemployed', confirmed: false);
        $rounded = 'Đã xác nhận: 35 / Tổng đã nhập: 45 (10 chờ xác nhận)';
        $this->assertStringContainsString($rounded, implode(' ', app(PeriodChecklist::class)->for($this->period)[0]['warnings']));

        $this->actingAs($this->demo('regulator'));
        foreach (['indicators', 'supply-demand', 'executive-dashboard'] as $page) {
            $this->get(route("backend.{$page}.index", ['period' => $this->period->id]))->assertOk()->assertSee($rounded)->assertSee(OpenPeriodEstimate::label())->assertDontSee('/ Tổng đã nhập: 44');
        }
        $hpi23 = collect(app(IndicatorBoard::class)->system($this->period))->firstWhere('code', 'HPI23');
        $this->assertSame([15, 40, true], [$hpi23['numerator'], $hpi23['denominator'], $hpi23['estimate']]);

        // Chốt rồi thì là số đúng, không còn nhãn.
        $this->lockPeriod($this->period);
        $this->assertSame([false, 36, 23, 13], [$this->report()['estimate'], $this->report()['total'], $this->report()['status']['employed'], $this->report()['status']['unemployed']]);
        foreach (['indicators', 'supply-demand', 'executive-dashboard'] as $page) {
            $this->get(route("backend.{$page}.index", ['period' => $this->period->id]))->assertOk()->assertSee('Đã xác nhận: 36 / Tổng đã nhập: 44 (8 chờ xác nhận)')->assertDontSee(OpenPeriodEstimate::label());
        }
    }

    /** Kỳ mẫu MOCK-2027: 279 đã xác nhận / 471 đã nhập, 192 chờ. Trang Chỉ số và trang Cung – cầu phải nói cùng một câu. */
    public function test_indicator_page_shows_the_same_waiting_count_as_supply_demand(): void
    {
        $sample = ReportingPeriod::where('code', 'MOCK-2027')->firstOrFail();
        $tally  = ConfirmationTally::of(LaborProfile::visibleTo(null), $sample);
        $this->assertSame([279, 471, 192], [$tally->confirmed, $tally->entered, $tally->pending()]);
        $page = fn (string $name) => $this->actingAs($this->demo('regulator'))->get(route("backend.{$name}.index", ['period' => $sample->id]))->assertOk();
        foreach (['indicators', 'supply-demand'] as $name) {
            $page($name)->assertSee('Đã xác nhận: 280 / Tổng đã nhập: 470 (190 chờ xác nhận)');
        }
        config(['reporting.open_period_rounding' => 1]);
        foreach (['indicators', 'supply-demand'] as $name) {
            $page($name)->assertSee('Đã xác nhận: 279 / Tổng đã nhập: 471 (192 chờ xác nhận)');
        }
    }

    public function test_the_unit_page_shows_the_exact_waiting_count(): void
    {
        $this->people(7, 'employed');
        $this->people(6, 'employed', confirmed: false);
        $this->actingAs($this->demo('org_manager'))->get(route('backend.indicators.index', ['period' => $this->period->id]))->assertOk()
            ->assertSee('Đã xác nhận: 7 / Tổng đã nhập: 13 (6 chờ xác nhận)')->assertDontSee('≈');
    }
}

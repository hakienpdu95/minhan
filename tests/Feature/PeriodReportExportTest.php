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
use App\Models\User;
use App\Models\Ward;
use App\Services\PeriodReport;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Tải báo cáo kỳ. Chạy trên DB dev, chỉ rollback bằng transaction. */
class PeriodReportExportTest extends TestCase
{
    use DatabaseTransactions;

    private int $next = 0;

    private function user(string $name): User
    {
        $user = User::where('email', "{$name}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    /** @param array<string, int> $seekers nghề => số người tìm việc */
    private function period(int $year, array $seekers, string $name = 'T', bool $lock = true): ReportingPeriod
    {
        $period = ReportingPeriod::create(['code' => "TEST-XK{$year}", 'name' => $name, 'starts_on' => "{$year}-01-01", 'ends_on' => "{$year}-12-31"])->refresh();
        $org    = Organization::where('slug', 'demo')->firstOrFail();
        foreach ($seekers as $job => $count) {
            for ($i = 0; $i < $count; $i++) {
                $person = Person::create(['full_name' => 'Người bí mật']);
                Consent::grant($person, $org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
                PersonIdentifier::register($person, sprintf('99995555%04d', ++$this->next));
                $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'employment_status' => 'unemployed', 'job_category_id' => JobCategory::where('code', $job)->value('id')]));
            }
            RecruitmentDemand::create(['organization_id' => $org->id, 'period_id' => $period->id, 'job_category_id' => JobCategory::where('code', $job)->value('id'), 'quantity' => 1200,
                'ward_code' => Ward::where('province_code', '25')->where('is_active', true)->value('ward_code'), 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        }
        if ($lock) {
            $period->submit($this->user('business_admin'));
            $period->approve($this->user('regulator'));
        }

        return $period->fresh();
    }

    private function url(ReportingPeriod $period, string $format = 'xlsx'): string
    {
        return route('backend.executive-dashboard.export', [$period, $format]);
    }

    /** @return array<string, list<list<mixed>>> */
    private function read(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'tst');
        file_put_contents($path, $content);
        $reader = new Reader();
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCells() as $cell) {
                    $this->assertNotInstanceOf(FormulaCell::class, $cell);
                }
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        unlink($path);

        return $sheets;
    }

    public function test_excel_matches_the_frozen_numbers_and_hides_small_groups(): void
    {
        $draft  = $this->period(2080, ['7421' => 9], lock: false);
        $period = $this->period(2081, ['7421' => 8, '2511' => 3], '=1+1');
        $before = $this->read($this->actingAs($this->user('regulator'))->get($this->url($period))->assertOk()->assertDownload('bao-cao-ky-test-xk2081.xlsx')->getContent());

        $this->assertSame('Báo cáo =1+1 (TEST-XK2081)', $before['Tổng hợp'][0][0]);
        $this->assertStringContainsString('Số liệu thử nghiệm', $before['Tổng hợp'][1][0]);
        $this->assertContains(['Hồ sơ lao động đã xác nhận', 11], $before['Tổng hợp']);
        $this->assertContains(['Cần tuyển', 2400], $before['Tổng hợp']);
        $this->assertStringContainsString($period->locked_at->format('d/m/Y H:i'), $before['Tổng hợp'][2][0]);
        $jobs = collect($before['Theo nghề'])->filter(fn ($row) => ($row[2] ?? null) === 1200)->values();
        $this->assertSame([['Ẩn', 1200, '–'], ['Ẩn', 1200, '–']], $jobs->map(fn ($row) => array_slice($row, 1))->all());
        $all = json_encode($before, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Người bí mật', $all);
        $this->assertStringNotContainsString($draft->code, $all);

        // Rút đồng ý sau khi chốt không làm đổi số trong file.
        Consent::whereIn('person_id', LaborProfile::where('period_id', $period->id)->select('person_id'))->get()->each->withdraw();
        $this->assertEquals($before, $this->read($this->get($this->url($period))->getContent()));
        $this->assertSame(2, DB::table('activity_log')->where('action', 'reporting_period.exported')->where('subject_id', $period->id)->count());
    }

    public function test_only_locked_periods_and_permitted_roles(): void
    {
        $draft = $this->period(2082, ['7421' => 8], lock: false);
        $page  = route('backend.executive-dashboard.index', ['period' => $draft->id]);
        $this->actingAs($this->user('regulator'))->get($page)->assertOk()->assertDontSee('Tải Excel')->assertSee('Chốt kỳ xong');
        foreach (['xlsx', 'pdf'] as $format) {
            $this->from($page)->get($this->url($draft, $format))->assertRedirect($page)->assertSessionHasErrors();
        }
        $this->get(str_replace('xlsx', 'csv', $this->url($draft)))->assertNotFound();

        $locked = $this->period(2083, ['7421' => 8]);
        $this->get(route('backend.executive-dashboard.index', ['period' => $locked->id]))->assertOk()->assertSee('Tải Excel')->assertSee('Tải PDF');
        foreach (['org_manager', 'training_center', 'business_admin', 'individual'] as $name) {
            TenantContext::flush();
            $this->actingAs($this->user($name))->get($this->url($locked))->assertForbidden();
        }
    }

    public function test_pdf_is_generated_from_the_same_sections(): void
    {
        $period = $this->period(2081, ['7421' => 8]);
        $html   = view('backend.executive-dashboard.pdf', ['period' => $period, 'sections' => app(PeriodReport::class)->sections($period), 'notes' => app(PeriodReport::class)->notes($period)])->render();
        $this->assertStringContainsString('1.200', $html);
        $this->assertStringContainsString('Số liệu thử nghiệm', $html);

        $this->assertStringStartsWith('%PDF-', $this->actingAs($this->user('regulator'))->get($this->url($period, 'pdf'))->assertOk()->getContent());
    }
}

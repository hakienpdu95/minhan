<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\ReportingPeriodStatus;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\PeriodChecklist;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Cảnh báo trước khi gửi duyệt kỳ. Chạy trên DB dev, chỉ rollback bằng transaction. */
class PeriodChecklistTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        // Ngày xa để kỳ nằm ở trang đầu danh sách.
        $this->period = ReportingPeriod::create(['code' => 'TEST-KT', 'name' => 'T', 'starts_on' => '2090-01-01', 'ends_on' => '2090-12-31'])->refresh();
        $this->org    = Organization::where('slug', 'demo')->firstOrFail();
    }

    private function user(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    private function warnings(): array
    {
        return array_column(app(PeriodChecklist::class)->for($this->period), 'warnings', 'stream');
    }

    public function test_warns_about_each_stream(): void
    {
        $this->assertSame([
            'Cung' => ['Chưa có hồ sơ lao động nào'], 'Cầu' => ['Chưa có nhu cầu tuyển dụng nào'], 'Đào tạo' => ['Chưa có ngành đào tạo nào'],
        ], $this->warnings());

        $person  = Person::create(['full_name' => 'T']);
        $consent = Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
        PersonIdentifier::register($person, '999966660001');
        $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id]));

        $source = DataSource::where('code', 'KHAO-SAT')->value('id');
        $job    = JobCategory::where('code', '2511')->value('id');
        $base   = ['period_id' => $this->period->id, 'data_source_id' => $source];
        $other  = Organization::where('id', '!=', $this->org->id)->where('is_system', false)->firstOrFail();
        [$a, $b, $c] = Ward::where('province_code', '25')->orderBy('ward_code')->limit(3)->pluck('ward_code')->map(fn ($ward, $i) => RecruitmentDemand::create([
            ...$base, 'organization_id' => $i === 0 ? $other->id : $this->org->id, 'job_category_id' => $job, 'ward_code' => $ward, 'quantity' => 5]))->all();
        $b->confirm($this->user('regulator'));
        $c->cancel(); // dòng đã hủy không tính

        $majors = AcademicMajor::where('major_level', 3)->where('is_active', true)->limit(3)->get();
        foreach ($majors as $i => $major) {
            TrainingOffering::create([...$base, 'organization_id' => $this->org->id, 'academic_major_id' => $major->id, 'job_category_id' => $i === 0 ? $job : null]);
        }
        $tool = TrainingEquipment::create([...$base, 'organization_id' => $this->org->id, 'name' => 'Máy', 'quantity' => 1]);
        $this->assertSame([
            'Cung' => [], 'Cầu' => ['1/2 nhu cầu chưa xác nhận'], 'Đào tạo' => ['3/3 ngành chưa xác nhận, chưa tính vào bảng cung – cầu', '1/1 dòng thiết bị chưa xác nhận', '2/3 ngành chưa gắn nghề, không so được với nhu cầu'],
        ], $this->warnings());

        // Danh mục đổi và người lao động rút đồng ý sau khi đã nhập.
        $majors[0]->update(['is_active' => false]);
        $consent->withdraw();
        $a->confirm($this->user('regulator'));
        TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->get()->each(function ($row) use ($job) {
            $row->update(['job_category_id' => $job]);
            $row->confirm($this->user('regulator'));
        });
        $tool->confirm($this->user('regulator'));
        $this->assertSame([
            'Cung' => ['Có hồ sơ nhưng không ai còn đồng ý, nên không có số để tổng hợp'], 'Cầu' => [], 'Đào tạo' => ['1 ngành không còn trong danh mục đang hiệu lực'],
        ], $this->warnings());
    }

    public function test_screen_warns_but_never_blocks(): void
    {
        $index = route('backend.reporting-periods.index');
        $show  = route('backend.reporting-periods.show', $this->period);
        $page  = $this->actingAs($this->user('business_admin'))->get($show)->assertOk();
        $page->assertSee('vẫn gửi duyệt được')->assertSee('Chưa có ngành đào tạo nào')->assertSee('148 xã chưa nộp');
        $page->assertSee('href="' . route('backend.training-data.index', ['period' => $this->period->id]) . '"', false);

        $this->post(route('backend.reporting-periods.submit', $this->period))->assertSessionHasNoErrors();

        // Người duyệt thấy cùng cảnh báo nhưng không có liên kết tới trang mình không vào được.
        $page = $this->actingAs($this->user('regulator'))->get($show)->assertOk()->assertSee('Chưa có ngành đào tạo nào');
        $page->assertDontSee('href="' . route('backend.training-data.index', ['period' => $this->period->id]) . '"', false);
        $this->post(route('backend.reporting-periods.approve', $this->period))->assertSessionHasNoErrors();
        $this->assertSame(ReportingPeriodStatus::Locked, $this->period->fresh()->status);

        // Đã chốt thì không kiểm tra nữa mà hiện số đã lưu và liên kết tải báo cáo.
        $page = $this->get($show)->assertOk();
        $this->assertSame([], $page->viewData('rows'));
        $this->assertSame(0, $page->viewData('figures')['total']);
        $page->assertSee(route('backend.executive-dashboard.export', [$this->period, 'pdf']), false);
        $this->actingAs($this->user('business_admin'))->get($show)->assertDontSee(route('backend.executive-dashboard.export', [$this->period, 'pdf']), false);
    }

    public function test_list_puts_work_first_and_does_not_query_per_period(): void
    {
        $rows = fn (string $role) => $this->actingAs($this->user($role))->get(route('backend.reporting-periods.index'))->assertOk()->viewData('rows');
        $mine = fn (string $role) => $rows($role)->firstWhere('code', 'TEST-KT');
        $this->assertSame(['Kiểm tra', 'Xem'], [$mine('business_admin')['action'], $mine('regulator')['action']]);
        $this->assertSame(0, $mine('business_admin')['labor']);

        // Ít người hơn ngưỡng thì không đưa con số ra trang.
        $person = Person::create(['full_name' => 'T']);
        Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
        PersonIdentifier::register($person, '999966660001');
        $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id]));
        $this->assertNull($mine('business_admin')['labor']);
        $this->assertSame('Dưới ' . config('reporting.min_cell_size'), $mine('business_admin')['few']);

        $this->period->submit($this->user('business_admin'));
        $this->assertSame(['Xem', 'Xét duyệt'], [$mine('business_admin')['action'], $mine('regulator')['action']]);
        $this->assertSame('TEST-KT', $rows('regulator')->first()['code']);

        $count = function () use ($rows) {
            \DB::flushQueryLog();
            \DB::enableQueryLog();
            $rows('business_admin');

            return count(\DB::getQueryLog());
        };
        $count();
        $before = $count();
        foreach (range(2091, 2099) as $year) {
            ReportingPeriod::create(['code' => "TEST-{$year}", 'name' => 'T', 'starts_on' => "{$year}-01-01", 'ends_on' => "{$year}-12-31"]);
        }
        $this->assertSame($before, $count());
    }

    public function test_presets_skip_periods_that_exist(): void
    {
        $this->travelTo('2035-05-10');
        $codes = fn () => array_column($this->actingAs($this->user('business_admin'))->get(route('backend.reporting-periods.index'))->viewData('presets'), null, 'code');
        $this->assertCount(14, $codes());
        $this->assertSame(['2035-04-01', '2035-06-30'], [$codes()['2035-Q2']['starts_on'], $codes()['2035-Q2']['ends_on']]);

        ReportingPeriod::create(['code' => 'KHAC-MA', 'name' => 'T', 'starts_on' => '2035-04-01', 'ends_on' => '2035-06-30']);
        $this->assertArrayNotHasKey('2035-Q2', $codes());
        $this->assertCount(13, $codes());
    }
}

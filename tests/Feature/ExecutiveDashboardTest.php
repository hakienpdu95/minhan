<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\ExecutiveOverview;
use App\Services\TrainingOrderWriter;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\SamplePeriods;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Trang điều hành. Chạy trên DB dev, chỉ rollback bằng transaction. */
class ExecutiveDashboardTest extends TestCase
{
    use DatabaseTransactions;

    private int $next = 0;

    private function user(string $name): User
    {
        $user = User::where('email', str_contains($name, '@') ? $name : "{$name}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    private function period(int $year): ReportingPeriod
    {
        return ReportingPeriod::create(['code' => "TEST-DH{$year}", 'name' => 'T', 'starts_on' => "{$year}-01-01", 'ends_on' => "{$year}-12-31"])->refresh();
    }

    private function fill(ReportingPeriod $period, array $seekers, array $needs): void
    {
        $org = Organization::where('slug', 'demo')->firstOrFail();
        foreach ($seekers as $job => $count) {
            for ($i = 0; $i < $count; $i++) {
                $person = Person::create(['full_name' => 'T']);
                Consent::grant($person, $org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
                PersonIdentifier::register($person, sprintf('99994444%04d', ++$this->next));
                $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $period->id, 'employment_status' => 'unemployed', 'job_category_id' => JobCategory::where('code', $job)->value('id')]));
            }
        }
        foreach ($needs as $job => $quantity) {
            RecruitmentDemand::create(['organization_id' => $org->id, 'period_id' => $period->id, 'job_category_id' => JobCategory::where('code', $job)->value('id'), 'quantity' => $quantity,
                'ward_code' => Ward::where('province_code', '25')->where('is_active', true)->value('ward_code'), 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')])->confirm($this->user('regulator'));
        }
    }

    private function overview(ReportingPeriod $period): array
    {
        $service = app(ExecutiveOverview::class);

        return $service->for($period->fresh(), $service->periods());
    }

    public function test_numbers_and_comparison_match_hand_count(): void
    {
        [$old, $new, $empty] = [$this->period(2081), $this->period(2082), $this->period(2083)];
        $this->fill($old, ['7421' => 6], ['7421' => 10]);
        $old->submit($this->user('business_admin'));
        $old->approve($this->user('regulator'));
        // 7421 thiếu 12, 2511 thừa 5: không bù cho nhau.
        $this->fill($new, ['7421' => 8, '2511' => 9], ['7421' => 20, '2511' => 4]);

        $data = $this->overview($new);
        $pick = fn (array $row) => [$row['period']->code, $row['frozen'], $row['total'], $row['seeking'], $row['demand'], $row['shortage'], $row['short_jobs']];
        $this->assertSame(['TEST-DH2082', false, 17, 17, 24, 12, 1], $pick($data['now']));
        $this->assertSame(['TEST-DH2081', true, 6, 6, 10, 4, 1], $pick($data['before']));
        $this->assertSame(['7421'], array_column($data['jobs'], 'key'));
        $this->assertSame(148, $data['progress']['wards']['total']);

        // Kỳ trống không che kỳ có số; kỳ cũ hơn không so với kỳ mới hơn.
        $this->assertFalse(app(ExecutiveOverview::class)->periods()->contains(fn ($p) => $p->is($empty)));
        $this->assertNotSame('TEST-DH2082', $this->overview($old)['before']['period']->code ?? null);
        $page = $this->actingAs($this->user('regulator'))->get(route('backend.executive-dashboard.index'))->assertOk();
        $this->assertTrue($page->viewData('period')->is($new));
        $page->assertSee('Tăng 14 so với TEST-DH2081')->assertSee('Tăng 8 so với TEST-DH2081')->assertSee('Số đã chốt')->assertSee('Ở 1 nghề');
        $this->get(route('backend.executive-dashboard.index', ['period' => $empty->id]))->assertNotFound();
        $this->get(route('backend.executive-dashboard.index', ['period' => 'x']))->assertRedirect();
    }

    public function test_small_groups_stay_hidden_everywhere(): void
    {
        [$old, $new] = [$this->period(2081), $this->period(2082)];
        $this->fill($old, ['7421' => 3], ['7421' => 10]);
        $this->fill($new, ['7421' => 8], ['7421' => 20]);
        $data = $this->overview($new);
        $this->assertSame([null, null, 0, 1], [$data['before']['total'], $data['before']['seeking'], $data['before']['shortage'], $data['before']['hidden_jobs']]);

        // Kỳ trước bị ẩn: không được suy ra qua mức tăng giảm.
        $page = $this->actingAs($this->user('regulator'))->get(route('backend.executive-dashboard.index', ['period' => $new->id]))->assertOk();
        $this->assertStringNotContainsString('Tăng 5 ', $page->content());
        $this->get(route('backend.executive-dashboard.index', ['period' => $old->id]))->assertOk()->assertSee('chưa kể 1 nghề bị ẩn số')->assertDontSee('>3<', false);
    }

    public function test_orders_are_totalled_without_names_and_access_is_limited(): void
    {
        $period = $this->period(2082);
        $this->fill($period, [], ['7421' => 20]);
        $school   = Organization::create(['name' => 'Trường thử điều hành', 'slug' => 'test-dieu-hanh', 'status' => 'active']);
        $offering = TrainingOffering::create(['organization_id' => $school->id, 'period_id' => $period->id, 'job_category_id' => JobCategory::where('code', '7421')->value('id'), 'enrollment_quota' => 30,
            'academic_major_id' => AcademicMajor::where('code', '520225')->where('education_level', 'college')->value('id'), 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        $offering->confirm($this->user('regulator'));
        $writer = app(TrainingOrderWriter::class);
        $demand = RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->sole();
        $order  = $writer->place($demand, $offering->id, 12, null, 'Ghi chú riêng', $this->user('org_manager'));
        $writer->accept($order, null, $this->user('training_center'));
        $writer->complete($order, 9, $this->user('training_center'));
        $writer->place($demand, $offering->id, 4, null, null, $this->user('org_manager'));

        $now = $this->overview($period)['now'];
        $this->assertSame([16, 12, 9, 30], [$now['ordered'], $now['taken'], $now['trained'], $now['quota']]);
        $url = route('backend.executive-dashboard.index', ['period' => $period->id]);
        $this->actingAs($this->user('regulator'))->get($url)->assertOk()->assertSee('1 nghề có đơn đang chờ')->assertDontSee('Trường thử điều hành')->assertDontSee('Ghi chú riêng')->assertDontSee('Xem theo nghề');
        foreach (['org_manager', 'training_center', 'business_admin', 'individual'] as $name) {
            TenantContext::flush();
            $this->actingAs($this->user($name))->get($url)->assertForbidden();
        }
        TenantContext::flush();
        $this->actingAs($this->user('super-admin@system.local'))->get($url)->assertOk();
    }

    public function test_previous_period_sample_loads_and_removes(): void
    {
        $this->artisan('sample:previous-period --remove')->assertSuccessful();
        $count  = fn () => array_map(fn ($t) => DB::table($t)->count(), ['reporting_periods', 'labor_profiles', 'recruitment_demands', 'training_offerings', 'reporting_period_snapshots', 'reporting_period_snapshot_values']);
        $before = $count();
        $this->artisan('sample:previous-period')->assertSuccessful();
        $period = ReportingPeriod::where('code', 'MOCK-2026')->sole();
        $row    = $this->overview($period)['now'];
        $this->assertTrue($row['frozen'] && $row['seeking'] > 0 && $row['rate'] > 0);
        $loaded = $count();
        $this->artisan('sample:previous-period')->assertSuccessful();
        $this->assertSame($loaded, $count());

        $demand = DB::table('recruitment_demands')->where('period_id', $period->id);
        $mock   = $demand->value('data_source_id');
        SamplePeriods::unlocked(fn () => (clone $demand)->limit(1)->update(['data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]));
        $this->artisan('sample:previous-period --remove')->assertFailed();
        $this->assertSame($loaded, $count());
        SamplePeriods::unlocked(fn () => (clone $demand)->update(['data_source_id' => $mock]));
        $this->artisan('sample:previous-period --remove')->assertSuccessful();
        $this->assertSame($before, $count());
    }
}

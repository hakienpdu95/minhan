<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose as Purpose;
use App\Enums\DataCategory as Category;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\Models\Organization;
use App\Support\SamplePeriods;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Models\JobCategory;
use RuntimeException;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class SupplyDemandReportTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private Organization $org;

    private array $jobs;

    private array $wards;

    private int $next = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = ReportingPeriod::create(['code' => 'MOCK-TEST-B7', 'name' => 'Kỳ B7', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->org    = Organization::where('slug', 'demo')->firstOrFail();
        $this->jobs   = array_map(fn ($p) => JobCategory::where('level_depth', 4)->where('code', 'like', "{$p}%")->orderBy('code')->value('id'), ['25', '52', '75']);
        $this->wards  = Ward::where('province_code', '25')->orderBy('ward_code')->limit(2)->pluck('ward_code')->all();
    }

    private function people(int $count, string $status, ?string $job, ?Organization $org = null): array
    {
        return array_map(function () use ($status, $job, $org) {
            $person = Person::create(['full_name' => 'T']);
            Consent::grant($person, $org ?? $this->org, Purpose::LaborStatistics, [Category::NationalId, Category::LaborProfile], 'v1', 'P');
            PersonIdentifier::register($person, sprintf('99994444%04d', ++$this->next));
            $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'employment_status' => $status, 'job_category_id' => $job, 'ward_code' => $this->wards[0]]));

            return $person;
        }, range(1, $count));
    }

    private function demand(int $job, int $quantity, ?Organization $org = null): RecruitmentDemand
    {
        return RecruitmentDemand::create([
            'organization_id' => ($org ?? $this->org)->id, 'job_category_id' => $this->jobs[$job], 'ward_code' => $this->wards[1], 'period_id' => $this->period->id,
            'quantity' => $quantity, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id'),
        ]);
    }

    private function report(?Organization $org = null): array
    {
        return app(SupplyDemandReport::class)->forPeriod($this->period, $org?->id);
    }

    public function test_totals_scope_and_withdrawal(): void
    {
        $other  = Organization::where('is_system', true)->firstOrFail();
        $people = $this->people(6, 'unemployed', $this->jobs[0]);
        $this->people(8, 'employed', $this->jobs[1]);
        $this->people(7, 'unemployed', $this->jobs[0], $other);
        $this->demand(0, 10);
        $this->demand(0, 4, $other);
        $this->demand(2, 99)->cancel();

        $mine = $this->report($this->org);
        $this->assertSame([14, 6, 8, 10], [$mine['total'], $mine['status']['unemployed'], $mine['status']['employed'], $mine['demand']]);
        $this->assertSame(42.9, $mine['rate']);
        $this->assertSame(['25', '52'], array_column($mine['jobs'], 'key'));
        $this->assertSame([6, 10, 4], [$mine['jobs'][0]['unemployed'], $mine['jobs'][0]['demand'], $mine['jobs'][0]['gap']]);
        $this->assertEqualsCanonicalizing($this->wards, array_column($mine['wards'], 'key'));

        $all = $this->report();
        $this->assertSame([21, 13, 14, 1], [$all['total'], $all['status']['unemployed'], $all['demand'], $all['jobs'][0]['gap']]);

        $people[0]->consents()->sole()->withdraw();
        $this->assertSame(5, $this->report($this->org)['status']['unemployed']);
    }

    public function test_small_groups_are_hidden_everywhere(): void
    {
        $this->people(20, 'employed', $this->jobs[0]);
        $this->people(9, 'unemployed', $this->jobs[0]);
        $this->people(2, 'unemployed', $this->jobs[1]);

        $report = $this->report();
        $this->assertSame(11, $report['status']['unemployed']);
        $this->assertSame([null, null], array_column($report['jobs'], 'unemployed'));
        $this->assertSame([null, null], array_column($report['jobs'], 'gap'));

        $this->people(1, 'inactive', null);
        $report = $this->report(); // nhóm 1 người kéo theo nhóm 11 người bị ẩn, cả cột và tỷ lệ cũng ẩn
        $this->assertNull($report['status']['inactive']);
        $this->assertNull($report['status']['unemployed']);
        $this->assertNull($report['rate']);
        $this->assertSame([null], array_values(array_unique(array_column($report['wards'], 'unemployed'))));
    }

    private function job(string $code): string
    {
        return JobCategory::where('code', $code)->value('id');
    }

    private function need(string $code, int $quantity, array $skills = []): void
    {
        $row = RecruitmentDemand::create(['organization_id' => $this->org->id, 'job_category_id' => $this->job($code), 'ward_code' => $this->wards[1], 'period_id' => $this->period->id,
            'quantity' => $quantity, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        $row->competencies()->sync(array_map(fn ($level) => ['min_level' => $level], $skills));
    }

    private function byJob(): array
    {
        return array_column(array_map(fn ($m) => [$m['key'], $m['unemployed'], $m['demand'], $m['gap']], $this->report()['matches']), null, 0);
    }

    public function test_jobs_are_matched_without_exposing_small_groups(): void
    {
        $this->people(12, 'unemployed', $this->job('2511'));
        $this->people(6, 'unemployed', $this->job('2512'));
        $this->people(8, 'unemployed', $this->job('5211'));
        $this->need('2511', 10);
        $this->need('2512', 9);
        $this->need('2513', 4); // có nhu cầu, không ai tìm
        $this->need('5211', 8);
        $this->assertEquals(['2511' => ['2511', 12, 10, -2], '2512' => ['2512', 6, 9, 3], '2513' => ['2513', 0, 4, 4], '5211' => ['5211', 8, 8, 0]], $this->byJob());

        // 3 người tìm nghề 2514 (không có nhu cầu nên không lên bảng): nếu 2511 và 2512 cùng hiện thì lấy nhóm 25 trừ đi là ra 3.
        $this->people(3, 'unemployed', $this->job('2514'));
        $rows = $this->byJob();
        $this->assertArrayNotHasKey('2514', $rows);
        $this->assertSame([12, null, 0, 8], [$rows['2511'][1], $rows['2512'][1], $rows['2513'][1], $rows['5211'][1]]);
        $this->assertNull($rows['2512'][3]);

        // Nhóm nghề bị ẩn thì mọi nghề trong nhóm cũng ẩn, kể cả nghề không có người tìm.
        $this->people(2, 'unemployed', $this->job('7511'));
        $this->need('7511', 5);
        $this->need('7512', 5);
        $report = $this->report();
        $groups = array_column($report['jobs'], 'unemployed', 'key');
        $rows   = $this->byJob();
        $this->assertSame([null, null, null, null], [$groups['75'], $groups['52'], $rows['7511'][1], $rows['7512'][1]]);
        $this->assertNull($rows['5211'][1]);
        $this->assertSame([null], array_values(array_unique(array_column($report['matches'], 'employed'))));
    }

    public function test_masked_jobs_cannot_be_recovered_by_subtraction(): void
    {
        $codes = ['2511', '2512', '2513', '2514', '2151', '2152', '5211', '5212'];
        mt_srand(7);
        $people = $this->people(90, 'inactive', null);
        foreach ($codes as $code) {
            $this->need($code, 1);
        }
        foreach (range(1, 6) as $round) {
            $real = array_fill_keys($codes, 0);
            $sizes = array_map(fn () => [0, 1, 2, 3, 4, 5, 6, 9][mt_rand(0, 7)], $codes);
            $plan  = array_merge(...array_map(fn ($code, $n) => array_fill(0, $n, $code), $codes, $sizes));
            LaborProfile::where('period_id', $this->period->id)->toBase()->update(['employment_status' => 'inactive', 'job_category_id' => null]);
            foreach ($plan as $i => $code) {
                $real[$code]++;
                LaborProfile::where('person_id', $people[$i]->id)->toBase()->update(['employment_status' => 'unemployed', 'job_category_id' => $this->job($code)]);
            }
            $report = $this->report();
            $groups = array_column($report['jobs'], 'unemployed', 'key');
            foreach (array_column($report['matches'], 'unemployed', 'key') as $code => $shown) {
                $this->assertTrue($shown === null || $shown === $real[$code], "vòng {$round} nghề {$code}");
                $this->assertFalse($shown !== null && $shown > 0 && $shown < 5);
            }
            foreach ($groups as $group => $total) {
                $cells  = array_filter(array_column($report['matches'], 'unemployed', 'key'), fn ($code) => str_starts_with((string) $code, (string) $group), ARRAY_FILTER_USE_KEY);
                $hidden = array_keys($cells, null, true);
                if ($total === null) {
                    $this->assertCount(count($cells), $hidden);
                } elseif ($hidden !== []) {
                    $this->assertGreaterThanOrEqual(5, $total - array_sum($cells));
                    $this->assertGreaterThanOrEqual(2, count($hidden));
                }
            }
        }
    }

    public function test_required_skills_and_matches_are_frozen(): void
    {
        $framework = \Modules\CompetencyFramework\Models\Competency::whereIn('code', ['PT-3.04', 'PT-3.05'])->orderBy('code')->pluck('id')->all();
        $this->people(7, 'unemployed', $this->job('2512'));
        $this->need('2512', 10, [$framework[0] => 3, $framework[1] => 2]);
        $this->need('2511', 4, [$framework[0] => 2]);
        $this->need('5211', 6);

        $live = $this->report();
        $this->assertSame([14, 20], [$live['demand_with_skills'], $live['demand']]);
        $this->assertSame([[14, 10], [10, 0]], array_map(fn ($r) => [$r['needed'], $r['advanced']], $live['skills']));
        $this->assertStringEndsWith('(nháp)', $live['skills'][0]['name']);

        $page = fn () => $this->actingAs(User::where('email', 'regulator@demo.test')->firstOrFail())->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk();
        $page()->assertSee('So khớp theo nghề')->assertSee('70%')->assertSee('PT-3.04')->assertSee('14/20');
        $this->lock();
        SamplePeriods::unlocked(fn () => RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->toBase()->update(['quantity' => 1]));
        $this->assertEquals(['frozen' => true] + $live, $this->report());

        // Kỳ chốt trước khi có phần này.
        SamplePeriods::unlocked(fn () => \Illuminate\Support\Facades\DB::table('reporting_period_snapshot_values')->where(fn ($q) => $q->whereIn('dimension', ['matches', 'skills'])->orWhere('item_key', 'demand_with_skills'))
            ->whereIn('snapshot_id', ReportingPeriodSnapshot::where('period_id', $this->period->id)->select('id'))->delete());
        $this->assertNull($this->report()['matches']);
        $page()->assertSee('trước khi hệ thống so khớp')->assertDontSee('Năng lực được yêu cầu nhiều nhất');
    }

    private function lock(): void
    {
        $this->period->submit(User::where('email', 'business_admin@demo.test')->firstOrFail());
        $this->period->approve(User::where('email', 'regulator@demo.test')->firstOrFail());
    }

    public function test_locked_period_keeps_its_numbers(): void
    {
        $other  = Organization::where('is_system', true)->firstOrFail();
        $people = $this->people(8, 'unemployed', $this->jobs[0]);
        $this->people(9, 'employed', $this->jobs[1]);
        $this->people(6, 'unemployed', $this->jobs[2], $other);
        $this->demand(0, 10);

        $service = app(SupplyDemandReport::class);
        $scopes  = [null, $this->org->id, $other->id];
        $live    = array_map(fn ($id) => $service->forPeriod($this->period, $id), $scopes);
        $this->assertFalse($live[0]['frozen']);
        $this->lock();

        foreach ($people as $person) {
            $person->consents()->sole()->withdraw();
        }
        JobCategory::where('level_depth', 2)->where('code', '25')->update(['name' => 'Tên mới']);

        foreach ($scopes as $i => $id) {
            $frozen = $service->forPeriod($this->period, $id);
            $this->assertTrue($frozen['frozen']);
            // Giống hệt trước khi chốt, kể cả tên và thứ tự dòng.
            $this->assertEquals(['frozen' => true] + $live[$i], $frozen);
            $this->assertSame(array_column($live[$i]['jobs'], 'key'), array_column($frozen['jobs'], 'key'));
        }
        $this->assertSame(0, $service->forPeriod($this->period, '00000000-0000-0000-0000-000000000000')['total']);
        $this->actingAs(User::where('email', 'regulator@demo.test')->firstOrFail())
            ->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk()->assertSee('Số đã lưu lúc chốt kỳ');
    }

    private function details(int $count, array $attributes): void
    {
        foreach ($this->people($count, 'employed', $this->jobs[0]) as $person) {
            tap(LaborProfile::where('person_id', $person->id)->sole())->update($attributes);
            $this->confirmAll($this->period->id);
        }
    }

    private function offering(string $code, string $level, ?int $job, ?int $quota, ?int $graduates, ?Organization $org = null, bool $confirmed = true): AcademicMajor
    {
        $major = AcademicMajor::where('code', $code)->where('education_level', $level)->firstOrFail();
        $row = TrainingOffering::create(['organization_id' => ($org ?? $this->org)->id, 'period_id' => $this->period->id, 'academic_major_id' => $major->id, 'enrollment_quota' => $quota, 'graduates' => $graduates,
            'job_category_id' => $job === null ? null : $this->jobs[$job], 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')]);
        $confirmed && $row->confirm(User::where('email', 'regulator@demo.test')->firstOrFail());

        return $major;
    }

    public function test_profile_details_and_training_comparison(): void
    {
        $other = Organization::where('is_system', true)->firstOrFail();
        $it    = $this->offering('480201', 'college', 0, 60, null);
        $this->offering('7480104', 'bachelor', 0, 25, 18);
        $this->offering('3401011', 'elementary', null, 20, 15);
        $this->offering('480201', 'intermediate', 1, 7, 7, $other);
        $this->offering('540131', 'intermediate', 0, 500, 500, null, false); // chưa xác nhận thì không tính

        $this->details(20, ['qualification_level' => 'untrained', 'digital_skill_level' => 'none', 'social_insurance' => 'none', 'wants_training' => true, 'training_major_id' => $it->id]);
        $this->details(10, ['qualification_level' => 'trained_uncertified', 'digital_skill_level' => 'basic', 'wants_training' => false]);
        $this->details(10, ['qualification_level' => 'college', 'digital_skill_level' => 'basic']);
        $this->people(10, 'employed', $this->jobs[0]); // chưa khai gì
        $this->demand(0, 9)->confirm(User::where('email', 'regulator@demo.test')->firstOrFail());
        $this->demand(1, 5);

        $r = $this->report($this->org);
        $this->assertSame([50.0, 25.0], [$r['trained_rate'], $r['certified_rate']]); // trên 40 người đã khai
        $this->assertSame([20, 10, 20], [$r['profile']['wants']['yes'], $r['profile']['wants']['no'], $r['profile']['wants']['?']]);
        $this->assertSame([20, 20, 10], [$r['profile']['digital']['none'], $r['profile']['digital']['basic'], $r['profile']['digital']['?']]);
        // Nhu cầu chưa xác nhận không được tính; tốt nghiệp chỉ cộng dòng có số; ngành chưa gắn nghề nằm cuối.
        $this->assertSame([['25', 9, 85, 18], ['?', 0, 20, 15]], array_map(fn ($row) => [$row['key'], $row['confirmed'], $row['quota'], $row['graduates']], $r['training_jobs']));
        // Ngành đại học không tính vào chỉ tiêu học nghề.
        $this->assertSame([['48', 20, 60], ['34', 0, 20]], array_map(fn ($row) => [$row['key'], $row['wants'], $row['quota']], $r['training_fields']));
        $this->assertSame('Máy tính và công nghệ thông tin', $r['training_fields'][0]['name']);
        $this->assertSame(67, $this->report()['training_fields'][0]['quota']);

        $this->assertSame([4, 3], [$r['offerings'], $r['offerings_confirmed']]);

        $service = app(SupplyDemandReport::class);
        $live    = array_map(fn ($id) => $service->forPeriod($this->period, $id), [null, $this->org->id, $other->id]);
        $this->lock();
        foreach ([null, $this->org->id, $other->id] as $i => $id) {
            $frozen = $service->forPeriod($this->period, $id);
            $this->assertEquals(['frozen' => true] + $live[$i], $frozen);
            $this->assertSame(array_column($live[$i]['training_jobs'], 'key'), array_column($frozen['training_jobs'], 'key'));
        }
        $page = fn () => $this->actingAs(User::where('email', 'regulator@demo.test')->firstOrFail())->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk();
        $page()->assertSee('Qua đào tạo 50,0%')->assertSee('Ngành chưa gắn nghề')->assertSee('đã xác nhận (4/5 ngành)');

        // Kỳ chốt trước khi có bước xác nhận đào tạo.
        SamplePeriods::unlocked(fn () => \Illuminate\Support\Facades\DB::table('reporting_period_snapshot_values')->whereIn('item_key', ['offerings', 'offerings_confirmed'])
            ->whereIn('snapshot_id', ReportingPeriodSnapshot::where('period_id', $this->period->id)->select('id'))->delete());
        $page()->assertSee('tự khai, chưa qua xác nhận');

        // Kỳ chốt trước khi có phần này: báo là không có số, không hiện số 0.
        SamplePeriods::unlocked(fn () => \Illuminate\Support\Facades\DB::table('reporting_period_snapshot_values')->whereNotIn('dimension', ['summary', 'status', 'formality', 'jobs', 'wards'])
            ->whereIn('snapshot_id', ReportingPeriodSnapshot::where('period_id', $this->period->id)->select('id'))->delete());
        $page()->assertSee('Kỳ này chốt trước khi')->assertDontSee('Trình độ chuyên môn');
    }

    public function test_small_groups_in_profile_details_are_hidden(): void
    {
        $major = $this->offering('480201', 'college', 0, 3, 2);
        $this->details(20, ['qualification_level' => 'college']);
        $this->details(9, ['qualification_level' => 'untrained']);
        $this->details(2, ['qualification_level' => 'master', 'wants_training' => true, 'training_major_id' => $major->id]);

        $r = $this->report($this->org);
        // Ẩn 2 người, và ẩn thêm nhóm kế để không trừ ngược được; tỷ lệ cần ô bị ẩn thì không công bố.
        $this->assertSame([null, null, 20], [$r['profile']['qualification']['master'], $r['profile']['qualification']['untrained'], $r['profile']['qualification']['college']]);
        $this->assertSame([null, null], [$r['trained_rate'], $r['certified_rate']]);
        $this->assertNull($r['profile']['wants']['yes']);
        $this->assertSame([null, 3], [$r['training_fields'][0]['wants'], $r['training_fields'][0]['quota']]); // số tự khai không phải số người lao động
    }

    public function test_snapshot_stores_only_masked_numbers_and_is_immutable(): void
    {
        $this->people(20, 'employed', $this->jobs[0]);
        $this->people(2, 'inactive', null);
        $this->lock();

        $snapshot = ReportingPeriodSnapshot::where('period_id', $this->period->id)->where('scope_key', 'province')->sole();
        $values   = $snapshot->values()->get();
        $this->assertSame([], $values->filter(fn ($v) => $v->metric !== 'demand' && $v->value > 0 && $v->value < 5)->all());
        $this->assertNull($values->where('dimension', 'status')->firstWhere('item_key', 'inactive')->value);

        foreach ([fn () => $snapshot->delete(), fn () => $values[0]->update(['value' => 99])] as $action) {
            try {
                $action();
                $this->fail('Phải bị chặn');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_period_is_not_locked_when_snapshot_fails(): void
    {
        $this->period->submit(User::where('email', 'business_admin@demo.test')->firstOrFail());
        $this->app->bind(SupplyDemandReport::class, fn () => throw new RuntimeException('hỏng'));

        try {
            $this->period->approve(User::where('email', 'regulator@demo.test')->firstOrFail());
            $this->fail('Phải lỗi');
        } catch (RuntimeException) {
            $this->assertSame('cho_duyet', $this->period->fresh()->status->value);
        }
    }

    public function test_access(): void
    {
        $this->people(6, 'employed', $this->jobs[0]);
        $url = route('backend.supply-demand.index', ['period' => $this->period->id]);

        $this->actingAs(User::where('email', 'individual@demo.test')->firstOrFail())->get($url)->assertForbidden();
        $this->actingAs(User::where('email', 'regulator@demo.test')->firstOrFail())->get($url)->assertOk()->assertSee('Toàn hệ thống');
        $staff = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $staff->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($staff)->get($url)->assertOk()->assertSee('Toàn đơn vị');
    }

    public function test_job_and_ward_rules(): void
    {
        [$person] = $this->people(1, 'unemployed', $this->jobs[0]);
        $profile  = $person->laborProfiles()->sole();

        foreach ([
            ['employment_status' => 'inactive'],
            ['job_category_id' => JobCategory::where('level_depth', 2)->value('id')],
            ['ward_code' => '99999'],
        ] as $bad) {
            try {
                $profile->fresh()->update($bad);
                $this->fail('Phải bị chặn: ' . json_encode($bad));
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}

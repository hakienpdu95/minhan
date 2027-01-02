<?php

namespace Tests\Feature;

use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Services\LaborProfileCarrier;
use App\Support\SharedFigures;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\RoleProfile\Models\RoleProfile;
use ReflectionMethod;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Các chỗ từng nghẽn khi 150 đơn vị làm cùng lúc (tests/load): giữ cho chúng không quay lại. */
class LoadSafetyTest extends TestCase
{
    use BuildsCoreTwin;
    use DatabaseTransactions;

    /** Người đã có hồ sơ trong kỳ thì không chép nữa, dù hồ sơ nằm ở dòng chính, dòng đã gộp hay dòng khác cùng gộp vào một người. */
    public function test_carrying_skips_people_already_entered_under_any_of_their_rows(): void
    {
        $from    = ReportingPeriod::where('code', 'MOCK-2027')->firstOrFail();
        $to      = ReportingPeriod::create(['code' => 'THU-2028', 'name' => 'Kỳ thử', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $actor   = $this->user('quan-ly-1');
        $carrier = app(LaborProfileCarrier::class);
        $query   = fn () => (new ReflectionMethod($carrier, 'candidates'))->invoke($carrier, $to, $from, $actor, null)->pluck('labor_profiles.person_id');
        $all     = $query();
        $this->assertGreaterThan(20, $all->count());

        [$same, $main, $old, $left, $right, $root, $free] = $all->take(7)->all();
        $enter = function (string $person) use ($from, $to) {
            $row = (array) DB::table('labor_profiles')->where('person_id', $person)->where('period_id', $from->id)->first();
            DB::table('labor_profiles')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'period_id' => $to->id, 'status' => 'cho_xac_nhan', 'confirmed_by' => null, 'confirmed_at' => null] + $row);
        };
        $merge = fn (string $row, string $into) => DB::table('persons')->where('id', $row)->update(['merged_into_person_id' => $into]);

        $enter($same);
        $this->assertEqualsCanonicalizing($all->diff([$same])->values()->all(), $query()->values()->all());

        $merge($old, $main);
        $enter($old);           // hồ sơ kỳ mới ở dòng cũ, kỳ trước ở dòng chính
        $this->assertNotContains($main, $query());

        $merge($left, $root);
        $merge($right, $root);
        $enter($left);          // hai dòng cùng gộp vào một người
        $after = $query();
        $this->assertNotContains($right, $after);
        $this->assertNotContains($root, $after);
        $this->assertContains($free, $after);
    }

    /** Bộ đệm nằm trong CSDL: đụng tới nó giữa giao dịch dài thì người đang đăng nhập phải chờ tới khi giao dịch xong. */
    public function test_carrying_through_the_web_never_touches_the_cache_table(): void
    {
        config(['cache.default' => 'database']);
        $to      = ReportingPeriod::create(['code' => 'THU-2028', 'name' => 'Kỳ thử', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $level   = DB::transactionLevel();
        $touched = [];
        DB::listen(function ($query) use (&$touched, $level) {
            DB::transactionLevel() > $level && preg_match('/^(insert|update|delete).*`cache/i', $query->sql) && $touched[] = $query->sql;
        });
        $actor = \App\Models\User::where('email', 'business_admin@demo.test')->firstOrFail();
        $this->actingAs($actor);
        $web = fn (bool $on) => (fn () => $this->isRunningInConsole = ! $on)->call($this->app); // nhật ký chỉ ghi phần HTTP khi chạy qua web
        $web(true);
        try {
            app(LaborProfileCarrier::class)->carry($to, $actor, null);
        } finally {
            $web(false);
        }
        $this->assertGreaterThan(20, LaborProfile::where('period_id', $to->id)->count());
        $this->assertSame([], array_unique($touched));
    }

    public function test_summary_counts_people_once_and_does_not_lock_by_range(): void
    {
        $unit    = $this->unit();
        $manager = $this->user('quan-ly-1');
        $profile = RoleProfile::where('organization_id', $unit->id)->where('status', 'active')->whereIn('job_position_id', DB::table('memberships')->where('organization_id', $unit->id)->whereNotNull('position_id')->select('position_id'))
            ->whereNotIn('job_position_id', GapSummary::where('status', GapSummary::DRAFT)->pluck('job_position_id'))->firstOrFail();
        $updates = [];
        DB::listen(function ($query) use (&$updates) {
            str_starts_with($query->sql, 'update `gap_analyses`') && $updates[] = $query->sql;
        });
        $builder = app(GapSummaryBuilder::class);
        $first   = $builder->draft($unit->id, $profile->job_position_id, $manager);
        $builder->finalize($first, $manager); // lần đếm lại thay kết quả lần trước
        $this->assertNotEmpty($updates);
        foreach ($updates as $sql) {
            $this->assertStringContainsString('where `gap_analyses`.`id` in', $sql);
        }
        $drafts = DB::table('gap_analyses')->where('role_profile_id', $profile->id)->where('status', 'draft')->pluck('person_id');
        $this->assertSame($drafts->unique()->count(), $drafts->count());
        $this->assertSame($first->fresh()->people_count, $drafts->count());
    }

    public function test_system_figures_are_shared_for_a_minute_and_match_the_direct_ones(): void
    {
        $period = ReportingPeriod::where('code', 'MOCK-2027')->firstOrFail();
        $viewer = \App\Models\User::where('email', 'regulator@demo.test')->firstOrFail();
        $pages  = ['executive-dashboard' => 'data', 'indicators' => 'system', 'supply-demand' => 'report'];
        $open   = function () use ($pages, $period, $viewer) {
            $seen = [];
            foreach ($pages as $page => $variable) {
                \App\Shared\Tenancy\TenantContext::flush();
                $data = $this->actingAs($viewer)->get("/dashboard/{$page}?period={$period->id}")->assertOk()->viewData($variable);
                if ($page === 'executive-dashboard') {
                    unset($data['tally']);
                }
                $seen[$page] = json_encode($data);
            }

            return $seen;
        };
        $direct = $open();
        config(['reporting.shared_seconds' => 60]);
        $this->assertSame($direct, $open());

        $reads = 0;
        DB::listen(function ($query) use (&$reads) {
            str_contains($query->sql, 'tmp_period_people') && $reads++;
        });
        $this->assertSame($direct, $open());
        $this->assertSame(0, $reads);
        $this->get("/dashboard/supply-demand?period={$period->id}")->assertSee('Số tính lúc');

        $this->travel(61)->seconds();
        $open();
        $this->assertGreaterThan(0, $reads);
    }

    public function test_shared_figures_never_serve_a_closed_period_or_an_old_state(): void
    {
        config(['reporting.shared_seconds' => 60]);
        $calls  = 0;
        $read   = function (ReportingPeriod $period) use (&$calls) {
            return SharedFigures::remember('thu', $period, function () use (&$calls) {
                return [++$calls];
            });
        };
        $open = new ReportingPeriod(['code' => 'A']);
        $open->forceFill(['id' => 'a', 'status' => 'nhap', 'updated_at' => now()]);
        $this->assertSame([1], $read($open)['data']);
        $this->assertSame([1], $read($open)['data']);
        $open->forceFill(['status' => 'cho_duyet']);
        $this->assertSame([2], $read($open)['data']);
        $open->forceFill(['status' => 'da_chot']);
        $this->assertSame([[3], null], array_values($read($open)));
        $this->assertSame([[4], null], array_values($read($open)));
    }
}

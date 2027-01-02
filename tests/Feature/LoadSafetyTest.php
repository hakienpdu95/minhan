<?php

namespace Tests\Feature;

use App\Enums\DataCategory;
use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Services\LaborProfileCarrier;
use App\Support\BatchMemo;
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

    /** Mỗi hồ sơ chép có đúng một dòng nhật ký; hỏng giữa chừng thì cả hồ sơ lẫn nhật ký của lượt đó cùng mất. */
    public function test_carried_profiles_and_their_audit_rows_are_all_or_nothing(): void
    {
        $to     = ReportingPeriod::create(['code' => 'THU-2028', 'name' => 'Kỳ thử', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $actor  = $this->user('quan-ly-1');
        $logs   = fn () => DB::table('activity_log')->where('action', 'labor_profile.created')->where('causer_id', $actor->id);
        $before = $logs()->count();
        $this->actingAs($actor);

        $seen = 0;
        LaborProfile::created(function () use (&$seen) {
            if (++$seen === 10) {
                throw new \RuntimeException('hỏng giữa chừng');
            }
        });
        try {
            app(LaborProfileCarrier::class)->carry($to, $actor, null);
            $this->fail('Phải báo lỗi.');
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, LaborProfile::where('period_id', $to->id)->count());
        $this->assertSame($before, $logs()->count());

        $done = app(LaborProfileCarrier::class)->carry($to, $actor, null)['carried'];
        $this->assertGreaterThan(20, $done);
        $this->assertSame($done, LaborProfile::where('period_id', $to->id)->count());
        $this->assertSame($done, $logs()->whereIn('subject_id', LaborProfile::where('period_id', $to->id)->pluck('id'))->distinct()->count('subject_id'));
        $this->assertSame($before + $done, $logs()->count());
    }

    /** Nạp trước cho cả lượt không được nới lỏng việc kiểm đồng ý từng người. */
    public function test_batch_reading_still_refuses_people_without_consent(): void
    {
        $profile = LaborProfile::whereHas('period', fn ($q) => $q->where('code', 'MOCK-2027'))->firstOrFail();
        $profile->person->consents()->update(['withdrawn_at' => now()]);
        $this->expectExceptionMessage('Chưa có căn cứ còn hiệu lực');
        BatchMemo::during(function () use ($profile) {
            BatchMemo::prime(["dong-y:{$profile->person_id}:" . DataCategory::LaborProfile->value => false]);
            $profile->fresh()->fill(['birth_year' => $profile->birth_year - 1])->save();
        });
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

    /** Bộ đệm chỉ giữ số toàn hệ thống đã làm tròn và ẩn nhóm nhỏ; ai tính cũng ra cùng số, và đơn vị không bao giờ nhận số từ đó. */
    public function test_shared_figures_do_not_cross_roles_or_units(): void
    {
        $period = ReportingPeriod::where('code', 'MOCK-2027')->firstOrFail();
        $unit   = \App\Models\User::where('email', 'business_admin@demo.test')->firstOrFail();
        $open   = function (\App\Models\User $user, string $page) use ($period) {
            \App\Shared\Tenancy\TenantContext::flush();

            return $this->actingAs($user)->get("/dashboard/{$page}?period={$period->id}");
        };
        $regulator = \App\Models\User::where('email', 'regulator@demo.test')->firstOrFail();
        config(['reporting.open_period_rounding' => 5]);
        $direct = $open($regulator, 'supply-demand')->viewData('report');
        $own    = $open($unit, 'supply-demand')->viewData('report');

        config(['reporting.shared_seconds' => 60]);
        \App\Shared\Tenancy\TenantContext::flush(); // lệnh theo lịch không có đơn vị nào đang chọn
        $this->artisan('figures:warm')->assertSuccessful();
        $this->assertEquals($direct, $open($regulator, 'supply-demand')->viewData('report'));
        $this->assertTrue($direct['estimate']);

        $this->assertEquals($own, $open($unit, 'supply-demand')->assertDontSee('Số tính lúc')->viewData('report'));
        $this->assertNotSame($direct['total'], $own['total']);
        $this->assertNull($open($unit, 'indicators')->viewData('system'));
    }

    /** Quá hạn hoặc có bản tổng hợp mới: người mở trang thấy ngay số cũ, số mới được tính sau khi trả trang. */
    public function test_expired_figures_are_served_at_once_and_refreshed_afterwards(): void
    {
        config(['reporting.shared_seconds' => 60]);
        $period = (new ReportingPeriod)->forceFill(['id' => 'a', 'status' => 'nhap', 'updated_at' => now()]);
        $calls  = 0;
        $read   = function (string $mark = '') use (&$calls, $period) {
            return SharedFigures::remember('thu', $period, function () use (&$calls) {
                return [++$calls];
            }, $mark)['data'];
        };
        $later = fn () => app(\Illuminate\Support\Defer\DeferredCallbackCollection::class)->invoke();

        $this->assertSame([1], $read());
        $this->travel(61)->seconds();
        $this->assertSame([1], $read());
        $this->assertSame([1], $read()); // người thứ hai cũng không phải chờ
        $this->assertSame(1, $calls);
        $later();
        $this->assertSame(2, $calls);
        $this->assertSame([2], $read());

        $this->assertSame([2], $read('ban-tong-hop-moi'));
        $later();
        $this->assertSame([3], $read('ban-tong-hop-moi'));

        $this->travel(31)->minutes();
        $this->assertSame([4], $read('ban-tong-hop-moi')); // số quá cũ thì tính lại rồi mới trả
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

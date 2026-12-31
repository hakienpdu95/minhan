<?php

namespace Tests\Feature;

use App\Models\ReportingPeriod;
use App\Support\SamplePeriods;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Kỳ giả lập đã chốt cũng bị khóa ở CSDL; chỉ lệnh gỡ dữ liệu mẫu mở được, và không mở được trên production. */
class SamplePeriodLockTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private ReportingPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = $this->period('MOCK-TEST-KHOA');
        $this->confirmed($this->profile($this->worker('999933350001'), $this->period));
        $this->lockPeriod($this->period);
    }

    private function change(): void
    {
        DB::table('labor_profiles')->where('period_id', $this->period->id)->update(['birth_year' => 1980]);
    }

    private function assertLocked(): void
    {
        foreach ([$this->change(...), fn () => DB::table('labor_profiles')->where('period_id', $this->period->id)->delete(),
            fn () => DB::table('reporting_period_snapshots')->where('period_id', $this->period->id)->delete(),
            fn () => DB::table('reporting_periods')->where('id', $this->period->id)->update(['status' => 'nhap'])] as $i => $write) {
            try {
                $write();
                $this->fail("Câu {$i} không bị chặn");
            } catch (QueryException $e) {
                $this->assertStringContainsString('da chot', $e->getMessage());
            }
        }
    }

    public function test_closed_sample_period_is_locked_everywhere(): void
    {
        $this->assertLocked();
        // Mở trong lệnh mẫu, đóng lại ngay cả khi lệnh hỏng giữa chừng.
        SamplePeriods::unlocked($this->change(...));
        $this->assertSame(1980, (int) DB::table('labor_profiles')->where('period_id', $this->period->id)->value('birth_year'));
        try {
            SamplePeriods::unlocked(fn () => throw new DomainException('hỏng'));
        } catch (DomainException) {
        }
        $this->assertLocked();
    }

    public function test_production_cannot_unlock_or_create_sample_periods(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertLocked();
        $this->assertThrows(fn () => SamplePeriods::unlocked($this->change(...)), RuntimeException::class);
        $this->assertLocked();
        foreach (['MOCK-2040', 'mock-2040'] as $code) {
            $this->assertThrows(fn () => $this->period($code, 2040), DomainException::class);
        }
        $this->assertSame('TEST-THAT', $this->period('TEST-THAT', 2040)->code);
    }

    /** Mở khóa kỳ giả lập không được kéo theo kỳ thật. */
    public function test_unlocking_does_not_touch_real_periods(): void
    {
        $real = $this->period('TEST-THAT-CHOT', 2041);
        $this->confirmed($this->profile($this->worker('999933350002'), $real));
        $this->lockPeriod($real);
        $this->expectException(QueryException::class);
        SamplePeriods::unlocked(fn () => DB::table('labor_profiles')->where('period_id', $real->id)->update(['birth_year' => 1980]));
    }

    public function test_no_trigger_keeps_the_open_exemption(): void
    {
        $rows = DB::select("SELECT TRIGGER_NAME name, ACTION_STATEMENT body FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND ACTION_STATEMENT LIKE '%MOCK-%'");
        $this->assertGreaterThanOrEqual(35, count($rows));
        foreach ($rows as $row) {
            $this->assertSame(substr_count($row->body, "'MOCK-%'"), substr_count($row->body, "'MOCK-%' OR " . SamplePeriods::VARIABLE . ' IS NULL)'), $row->name);
        }
    }
}

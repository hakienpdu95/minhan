<?php

namespace Tests\Feature;

use App\Models\LaborProfile;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\LaborProfileCarrier;
use App\Services\LaborProfileConfirmer;
use App\Shared\Tenancy\Models\Organization;
use App\Support\PeriodLock;
use Closure;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\BuildsWorkers;
use Tests\TestCase;

/**
 * Hai đơn vị chép, xác nhận cùng một kỳ không chờ nhau. Dùng hai kết nối thật nên dữ liệu phải lưu hẳn vào CSDL test rồi dọn ở tearDown:
 * kết nối thứ nhất làm xong nhưng CHƯA lưu, kết nối thứ hai làm tiếp với thời gian chờ khóa một giây.
 */
class PeriodConcurrencyTest extends TestCase
{
    use BuildsWorkers;

    private string $main;

    private int $lastLog;

    private ReportingPeriod $old;

    private ReportingPeriod $now;

    /** @var array<string, array{org: Organization, officer: User, people: list<string>, ward: string}> */
    private array $units = [];

    private Organization $current;

    protected function setUp(): void
    {
        parent::setUp();
        $this->main    = DB::getDefaultConnection();
        $this->lastLog = (int) DB::table('activity_log')->max('id');
        config(['database.connections.second' => config("database.connections.{$this->main}")]);
        PeriodLock::$wait = 1;
        DB::transaction(function () {
            $this->old = $this->period('TEST-SS-TRUOC', 2050);
            $this->now = $this->period('TEST-SS', 2051);
            foreach (['a' => '04792', 'b' => '04795'] as $key => $ward) {
                $this->current = Organization::create(['name' => "Đơn vị thử song song {$key}", 'slug' => "test-song-song-{$key}", 'status' => 'active']);
                $people = [];
                foreach (range(1, 4) as $i) {
                    $people[] = ($person = $this->worker(sprintf('9999336%s%04d', $key === 'a' ? 1 : 2, $i)))->id;
                    $this->confirmed($this->profile($person, $this->old, ['ward_code' => $ward]));
                }
                $this->units[$key] = ['org' => $this->current, 'officer' => $this->account('ward_officer', [$ward]), 'people' => $people, 'ward' => $ward];
            }
        });
    }

    protected function org(): Organization
    {
        return $this->current;
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->main);
        foreach (['second', $this->main] as $name) {
            while (DB::connection($name)->transactionLevel() > 0) {
                DB::connection($name)->rollBack();
            }
        }
        DB::purge('second');
        PeriodLock::$wait = PeriodLock::WAIT;

        $people = array_merge(...array_column($this->units, 'people'));
        $orgs   = array_map(fn ($unit) => $unit['org']->id, $this->units);
        $users  = array_map(fn ($unit) => $unit['officer']->id, $this->units);
        DB::transaction(function () use ($people, $orgs, $users) {
            DB::table('labor_profiles')->whereIn('person_id', $people)->whereNotNull('carried_from_id')->delete();
            DB::table('labor_profiles')->whereIn('person_id', $people)->delete();
            DB::table('consents')->whereIn('person_id', $people)->delete();
            DB::table('person_identifiers')->whereIn('person_id', $people)->delete();
            DB::table('persons')->whereIn('id', $people)->orWhereIn('user_id', $users)->delete();
            DB::table('model_has_roles')->whereIn('model_id', $users)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
            DB::table('organizations')->whereIn('id', $orgs)->delete();
            DB::table('reporting_periods')->whereIn('id', [$this->old->id, $this->now->id])->delete();
            DB::table('activity_log')->where('id', '>', $this->lastLog)->delete();
        });
        parent::tearDown();
    }

    /** Chạy trên kết nối thứ hai; kết nối thứ nhất giữ nguyên giao dịch đang mở. */
    private function elsewhere(Closure $action): mixed
    {
        DB::setDefaultConnection('second');
        try {
            DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

            return $action();
        } finally {
            DB::setDefaultConnection($this->main);
        }
    }

    private function carry(string $key): array
    {
        setPermissionsTeamId($this->units[$key]['org']->id);

        return app(LaborProfileCarrier::class)->carry($this->now->fresh(), $this->units[$key]['officer']->fresh(), $this->units[$key]['org']->id);
    }

    private function confirm(string $key): array
    {
        $unit = $this->units[$key];
        setPermissionsTeamId($unit['org']->id);

        return app(LaborProfileConfirmer::class)->confirmMany($this->now->fresh(), LaborProfile::visibleTo($unit['org']->id)->where('ward_code', $unit['ward']), $unit['officer']->fresh(), "{$unit['org']->id}:{$unit['ward']}");
    }

    public function test_two_units_carry_and_confirm_the_same_period_without_waiting(): void
    {
        DB::beginTransaction();
        $this->assertSame(4, $this->carry('a')['carried']);
        $started = microtime(true);
        $this->assertSame(4, $this->elsewhere(fn () => $this->carry('b'))['carried']);
        $this->assertLessThan(1.0, microtime(true) - $started);
        DB::commit();
        $this->assertSame(8, LaborProfile::where('period_id', $this->now->id)->count());

        // Chép xong còn thiếu thâm niên và người nhập là chính cán bộ, nên bổ sung để có hồ sơ đủ điều kiện.
        DB::table('labor_profiles')->where('period_id', $this->now->id)->update(['trade_experience_years' => 5, 'entered_by' => null]);
        DB::beginTransaction();
        $this->assertSame(4, $this->confirm('a')['confirmed']);
        $this->assertSame(4, $this->elsewhere(fn () => $this->confirm('b'))['confirmed']);
        DB::commit();
        $this->assertSame(8, LaborProfile::where('period_id', $this->now->id)->where('status', 'da_xac_nhan')->count());
    }

    public function test_the_same_unit_runs_one_at_a_time(): void
    {
        $this->elsewhere(fn () => PeriodLock::forUnit($this->now->id, $this->units['a']['org']->id . ':04792', function () {
            DB::setDefaultConnection($this->main);
            try {
                $this->carry('a');
                $this->fail('Lượt thứ hai của cùng đơn vị phải bị từ chối');
            } catch (DomainException $e) {
                $this->assertStringContainsString('đang có một lượt', $e->getMessage());
            }
            $this->assertSame(4, $this->carry('b')['carried']);
            DB::setDefaultConnection('second');
        }));
        $this->assertSame([4, 0], [$this->carry('a')['carried'], $this->carry('a')['carried']]);
    }

    public function test_sending_or_closing_the_period_waits_for_running_writers(): void
    {
        DB::beginTransaction();
        $this->carry('a');
        try {
            $this->elsewhere(fn () => $this->now->fresh()->submit($this->demo('business_admin')));
            $this->fail('Không được gửi duyệt khi còn lượt ghi chưa lưu');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1205', $e->getMessage());
        }
        DB::commit();
        $this->assertSame('nhap', $this->now->fresh()->status->value);

        // Chiều ngược lại: đang giữ kỳ để chốt thì lượt ghi mới phải chờ.
        DB::beginTransaction();
        ReportingPeriod::whereKey($this->now->id)->lockForUpdate()->firstOrFail();
        try {
            $this->elsewhere(fn () => $this->carry('b'));
            $this->fail('Lượt ghi phải chờ thao tác chốt');
        } catch (QueryException $e) {
            $this->assertStringContainsString('1205', $e->getMessage());
        }
        DB::rollBack();
    }
}

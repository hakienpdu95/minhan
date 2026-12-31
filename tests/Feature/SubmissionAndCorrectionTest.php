<?php

namespace Tests\Feature;

use App\Enums\CorrectionStatus;
use App\Enums\SubmissionStatus;
use App\Models\LaborProfile;
use App\Models\PeriodCorrection;
use App\Models\PeriodSubmission;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\ReportingPeriodSnapshotValue;
use App\Models\User;
use App\Services\SupplyDemandReport;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Đơn vị nộp số liệu, nơi nhận trả hoặc nhận; đính chính số đã chốt; thông báo. */
class SubmissionAndCorrectionTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private ReportingPeriod $period;

    private User $officer;

    private User $department;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period     = $this->period(year: now()->subDays(2)->year);
        $this->officer    = $this->account('ward_officer', ['04792']);
        $this->department = $this->demo('business_admin');
    }

    private function submitLabor(?User $user = null)
    {
        return $this->actingAs($user ?? $this->officer)->from('/dashboard')->post(route('backend.period-submissions.store'), ['period_id' => $this->period->id, 'stream' => 'labor', 'key' => '04792']);
    }

    public function test_submit_locks_the_unit_until_returned(): void
    {
        $this->submitLabor()->assertSessionHasErrors(); // chưa có hồ sơ nào
        $profile = $this->profile($this->worker('999944440001'), $this->period);
        $this->submitLabor($this->account('ward_officer', ['04795']))->assertSessionHasErrors(); // không phải xã của mình
        $this->period->update(['due_on' => today()->subDay()]);
        $this->submitLabor()->assertSessionHasNoErrors();

        $row = PeriodSubmission::sole();
        $this->assertSame([SubmissionStatus::Submitted, 1, true], [$row->status, $row->unconfirmed_count, $row->is_late]);
        $this->submitLabor()->assertSessionHasErrors(); // nộp hai lần
        foreach ([fn () => $profile->fresh()->update(['birth_year' => 1980]), fn () => $this->profile($this->worker('999944440002'), $this->period)] as $write) {
            try {
                $write();
                $this->fail('Đơn vị đã nộp thì không sửa được');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }

        $url = fn (string $action) => route("backend.period-submissions.{$action}", $row);
        $this->post($url('return'), ['reason' => 'Tự trả cho mình'])->assertSessionHasErrors();
        $this->actingAs($this->department)->get(route('backend.period-submissions.index', ['period' => $this->period->id]))->assertOk()->assertSee('Nộp trễ hạn')->assertSee('dưới 5');
        $this->post($url('return'), ['reason' => 'x'])->assertSessionHasErrors();
        $this->post($url('return'), ['reason' => 'Thiếu trình độ'])->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->get(route('backend.period-submissions.index', ['period' => $this->period->id]))->assertOk()->assertSee('Thiếu trình độ')->assertSee('Nộp lại');
        $profile->fresh()->update(['birth_year' => 1980]);

        $this->submitLabor()->assertSessionHasNoErrors();
        $this->actingAs($this->department)->post($url('accept'))->assertSessionHasNoErrors();
        $this->assertSame(SubmissionStatus::Accepted, $row->fresh()->status);
        $this->actingAs($this->officer)->post($url('reopen'), ['reason' => 'Muốn sửa'])->assertSessionHasErrors(); // đã nhận thì phải nhờ nơi nhận trả
    }

    /** Kỳ đã chốt có 12 người; trả về ô tổng và ô đang làm việc. */
    private function closed(): void
    {
        foreach (range(1, 12) as $i) {
            $this->confirmed($this->profile($this->worker(sprintf('99994445%04d', $i)), $this->period));
        }
        $this->lockPeriod($this->period);
    }

    private function draft(array $items): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->department)->post(route('backend.period-corrections.store'), ['period_id' => $this->period->id, 'reason' => 'Một người bị đếm hai lần', 'items' => $items]);
    }

    public function test_correction_needs_two_people_and_reports_read_snapshot_plus_correction(): void
    {
        $this->closed();
        $figures = fn () => app(SupplyDemandReport::class)->forPeriod($this->period->fresh(), null);
        $before  = $figures();
        $this->assertSame([12, []], [$before['total'], $before['corrections']]);
        $snapshot = fn () => ReportingPeriodSnapshotValue::whereIn('snapshot_id', ReportingPeriodSnapshot::where('period_id', $this->period->id)->select('id'))->orderBy('id')->get()->toJson();
        $stored   = $snapshot();

        $this->actingAs($this->department)->get(route('backend.period-corrections.create', ['period' => $this->period->id]))->assertOk()->assertSee('Số gốc')->assertSee('Chênh lệch');
        $this->draft([['cell' => 'summary|total|count', 'value' => 12, 'evidence' => 'BB']])->assertSessionHasErrors(); // không đổi gì
        $this->draft([['cell' => 'summary|total|count', 'value' => 11, 'evidence' => '']])->assertSessionHasErrors();
        $this->draft([['cell' => 'summary|total|count', 'value' => 11, 'evidence' => 'BB 01'], ['cell' => 'status|employed|count', 'value' => 11, 'evidence' => 'BB 01']])->assertSessionHasNoErrors();
        $row = PeriodCorrection::sole();
        $url = fn (string $action) => route("backend.period-corrections.{$action}", $row);
        $this->assertSame(12, $figures()['total']);
        $this->post($url('submit'))->assertSessionHasNoErrors();

        // Người lập không tự duyệt: thiếu quyền, có quyền cũng bị chặn, và CSDL chặn tiếp.
        $this->post($url('approve'))->assertForbidden();
        $both = $this->account('regulator');
        DB::table('period_corrections')->where('id', $row->id)->update(['created_by' => $both->id]);
        $this->actingAs($both)->post($url('approve'))->assertSessionHasErrors();
        try {
            DB::table('period_corrections')->where('id', $row->id)->update(['status' => 'da_duyet', 'approved_by' => $both->id, 'approved_at' => now()]);
            $this->fail('CHECK phải chặn người lập tự duyệt');
        } catch (QueryException) {
            $this->assertSame(CorrectionStatus::Pending, $row->fresh()->status);
        }

        $this->actingAs($this->demo('regulator'))->post($url('approve'))->assertSessionHasNoErrors();
        $after = $figures();
        $this->assertSame([11, 11, 12, 2], [$after['total'], $after['status']['employed'], $after['corrections'][0]->original, count($after['corrections'])]);
        $this->assertSame($stored, $snapshot()); // số gốc còn nguyên
        $this->get($url('show'))->assertOk()->assertSee('Số sau đính chính')->assertSee('-1');
        $this->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk()->assertSee('Số đã đính chính sau khi chốt');
        $this->get(route('backend.executive-dashboard.index', ['period' => $this->period->id]))->assertOk();

        // Hồ sơ gốc có đổi thế nào thì số của kỳ đã chốt cũng không tính lại.
        LaborProfile::where('period_id', $this->period->id)->first()->person->consents()->sole()->withdraw();
        $this->assertSame(11, $figures()['total']);

        // Đính chính đã duyệt thì khóa cứng.
        $this->expectException(QueryException::class);
        DB::table('period_correction_items')->where('correction_id', $row->id)->update(['corrected_value' => 1]);
    }

    public function test_correction_only_for_closed_periods_and_keeps_small_groups_hidden(): void
    {
        $this->draft([['cell' => 'summary|total|count', 'value' => 1, 'evidence' => 'BB']])->assertSessionHasErrors();
        $this->closed();
        $this->draft([['cell' => 'status|employed|count', 'value' => 3, 'evidence' => 'BB'], ['cell' => 'summary|total|count', 'value' => 3, 'evidence' => 'BB']])->assertSessionHasNoErrors();
        $row = PeriodCorrection::sole();
        $this->post(route('backend.period-corrections.submit', $row));
        $this->actingAs($this->demo('regulator'))->post(route('backend.period-corrections.approve', $row))->assertSessionHasNoErrors();
        $report = app(SupplyDemandReport::class)->forPeriod($this->period->fresh(), null);
        $this->assertSame([null, null], [$report['total'], $report['status']['employed']]);
    }

    public function test_notifications_carry_no_personal_data(): void
    {
        DB::table('notifications')->delete();
        $worker = $this->worker('999944440009', 'Trần Bí Mật');
        $this->profile($worker, $this->period);
        $this->period->update(['due_on' => today()->addDays(7)]);
        $this->artisan('periods:remind-deadlines')->assertSuccessful();
        $this->submitLabor();
        $this->actingAs($this->department)->post(route('backend.period-submissions.return', PeriodSubmission::sole()), ['reason' => 'Hỏi lại Trần Bí Mật 999944440009'])->assertSessionHasNoErrors();
        $this->confirmAll($this->period->id);
        $this->period->fresh()->submit($this->department);
        $this->period->fresh()->approve($this->demo('regulator'));

        $sent = DB::table('notifications')->pluck('data');
        $this->assertGreaterThan(3, $sent->count());
        $this->assertTrue(DB::table('notifications')->where('notifiable_id', $this->officer->id)->exists());
        $emails = User::pluck('email')->all();
        foreach ($sent as $data) {
            $text = json_encode(json_decode($data, true), JSON_UNESCAPED_UNICODE);
            foreach (['Trần Bí Mật', '9999444', $this->officer->name, $this->department->name, ...$emails] as $private) {
                $this->assertStringNotContainsString($private, $text);
            }
        }
    }
}

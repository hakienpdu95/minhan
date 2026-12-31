<?php

namespace Tests\Feature;

use App\Enums\ParticipantStatus;
use App\Models\IndicatorValue;
use App\Models\ReportingPeriod;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\IndicatorBoard;
use App\Services\IndicatorCalculator;
use App\Services\OrderParticipants;
use App\Services\TrainingOrderWriter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Services\GapSummaryBuilder;
use Tests\BuildsUpskilling;
use Tests\TestCase;

/** HPI14, HPI31 từ bản tổng hợp khoảng cách; hoàn thành đơn đào tạo xếp kỳ theo ngày cần. */
class CompetencyIndicatorTest extends TestCase
{
    use BuildsUpskilling, DatabaseTransactions;

    private function period(int $from = -10, int $to = 60): ReportingPeriod
    {
        return ReportingPeriod::create(['code' => 'MOCK-TEST-' . $from, 'name' => 'Kỳ thử', 'starts_on' => today()->addDays($from), 'ends_on' => today()->addDays($to)])->refresh();
    }

    private function rows(ReportingPeriod $period, string $code, string $type = 'total')
    {
        return app(IndicatorCalculator::class)->compute($period)->where('code', $code)->where('dimension_type', $type);
    }

    private function item(array $items, string $name): array
    {
        return collect($items)->first(fn ($item) => in_array($name, [$item['code'], $item['name']], true));
    }

    /** Đối chiếu với cách tính độc lập, đi từ từng người trong kết quả phân tích. */
    private function expected(GapSummary $summary): array
    {
        $people = DB::table('gap_analyses')->where('role_profile_id', $summary->role_profile_id)->where('status', 'draft')->pluck('id');
        $rows   = DB::table('gap_analysis_items as i')->join('role_profile_competencies as r', 'r.id', '=', 'i.role_profile_competency_id')->whereIn('i.gap_analysis_id', $people)->get(['i.gap_analysis_id', 'i.gap_category', 'i.numeric_gap', 'r.target_level']);
        $bad    = ['insufficient_data', 'expired'];
        $full   = $rows->groupBy('gap_analysis_id')->filter(fn ($items) => $items->whereIn('gap_category', $bad)->isEmpty());
        $known  = $rows->whereNotIn('gap_category', $bad);

        return ['HPI14' => [$full->filter(fn ($items) => $items->where('gap_category', 'unmet')->isEmpty())->count(), $full->count(), $people->count()],
            'HPI31' => [(int) $known->sum(fn ($item) => max(0, $item->numeric_gap)), (int) $known->sum('target_level'), $rows->count()]];
    }

    public function test_totals_add_numerators_and_denominators_of_the_latest_summaries(): void
    {
        $period  = $this->period();
        $current = $this->newSummary(); // thay bản cũ: chỉ bản này được tính
        $rows    = fn (string $code) => $this->rows($period, $code, 'gap_summary');
        $this->assertFalse($rows('HPI14')->contains('dimension_key', GapSummary::chain($current->organization_id, $current->job_position_id)->where('version_no', $current->version_no - 1)->value('id')));
        foreach ($this->expected($current) as $code => [$numerator, $denominator, $population]) {
            $row = $rows($code)->firstWhere('dimension_key', $current->id);
            $this->assertSame([$numerator, $denominator, $population], [$row->numerator, $row->denominator, $row->population_count], $code);
            $total = $this->rows($period, $code)->sole();
            $this->assertSame([$rows($code)->sum('numerator'), $rows($code)->sum('denominator')], [$total->numerator, $total->denominator]);
        }

        // Thêm một đơn vị cùng vị trí, ít người hơn nhiều: tổng là cộng tử, cộng mẫu, không phải trung bình hai tỷ lệ.
        $copy = $this->clone($current, assessed: 100, meeting: 100);
        $mine = $rows('HPI14')->firstWhere('dimension_key', $current->id);
        $sum  = $this->rows($period, 'HPI14')->sole();
        $this->assertSame([$mine->numerator + 100, $mine->denominator + 100], [$sum->numerator, $sum->denominator]);
        $this->assertNotNull($rows('HPI14')->firstWhere('dimension_key', $copy));

        // Bản chốt sau ngày cuối kỳ không tính vào kỳ.
        $this->assertCount(0, $this->rows($this->period(-40, -20), 'HPI14', 'gap_summary'));
    }

    /** Bản tổng hợp đã chốt của một đơn vị khác, chép từ bản có sẵn; chèn thẳng vì chỉ cần số để cộng. */
    private function clone(GapSummary $summary, int $assessed, int $meeting): string
    {
        $id   = (string) Str::uuid7();
        $else = DB::table('organizations')->where('is_synthetic', true)->where('id', '!=', $summary->organization_id)->value('id');
        $item = (array) DB::table('gap_summary_items')->where('gap_summary_id', $summary->id)->first();
        DB::table('gap_summaries')->insert([...(array) DB::table('gap_summaries')->where('id', $summary->id)->first(), 'id' => $id, 'organization_id' => $else, 'version_no' => 1, 'status' => 'draft', 'finalized_by' => null, 'finalized_at' => null,
            'people_count' => $assessed, 'people_assessed' => $assessed, 'people_meeting_min' => $meeting]);
        DB::table('gap_summary_items')->insert([...$item, 'id' => $row = (string) Str::uuid7(), 'gap_summary_id' => $id, 'people_count' => $assessed, 'meets_target' => $assessed, 'at_min_below_target' => 0, 'below_min' => 0, 'insufficient_data' => 0, 'needs_reverification' => 0]);
        DB::table('gap_summary_item_levels')->insert(['id' => (string) Str::uuid7(), 'gap_summary_item_id' => $row, 'level_value' => $item['target_level'], 'people_count' => $assessed]);
        DB::table('gap_summaries')->where('id', $id)->update(['status' => 'finalized', 'finalized_by' => $summary->finalized_by, 'finalized_at' => now()]);

        return $id;
    }

    public function test_reverification_only_lowers_coverage(): void
    {
        $period = $this->period();
        $before = $this->rows($period, 'HPI31')->sole();
        $summary = $this->summary();
        $draft   = app(GapSummaryBuilder::class)->draft($summary->organization_id, $summary->job_position_id, $this->user('quan-ly-1'));
        $item    = $draft->items()->where('competency_id', $this->competency('LOI-01'))->sole();
        $level   = $item->levels()->where('people_count', '>=', 1)->where('level_value', '>=', $item->target_level)->firstOrFail();
        // Một người đang đạt mục tiêu chuyển sang "cần xác minh lại".
        $level->update(['people_count' => $level->people_count - 1]);
        $item->update(['meets_target' => $item->meets_target - 1, 'needs_reverification' => $item->needs_reverification + 1]);
        $draft->forceFill(['status' => 'finalized', 'finalized_by' => $this->user('quan-ly-1')->id, 'finalized_at' => now()])->save();

        $after = $this->rows($period, 'HPI31')->sole();
        $this->assertSame([$before->numerator, $before->denominator - $item->target_level, $before->covered_count - 1, $before->population_count, $before->details['reverify'] + 1],
            [$after->numerator, $after->denominator, $after->covered_count, $after->population_count, $after->details['reverify']]);
    }

    public function test_summaries_from_before_the_two_columns_are_reported_not_guessed(): void
    {
        $period  = $this->period();
        $summary = $this->summary();
        $draft   = app(GapSummaryBuilder::class)->draft($summary->organization_id, $summary->job_position_id, $this->user('quan-ly-1'));
        $draft->forceFill(['people_assessed' => null, 'people_meeting_min' => null])->save();
        $draft->forceFill(['status' => 'finalized', 'finalized_by' => $this->user('quan-ly-1')->id, 'finalized_at' => now()])->save();
        $this->assertNull($this->rows($period, 'HPI14', 'gap_summary')->firstWhere('dimension_key', $draft->id));
        $this->assertSame(1, $this->rows($period, 'HPI14')->sole()->details['uncounted']);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/gap_summaries_meeting_min/');
        DB::table('gap_summaries')->insert([...(array) DB::table('gap_summaries')->where('id', $draft->id)->first(), 'id' => (string) Str::uuid7(), 'version_no' => 99, 'status' => 'draft', 'finalized_by' => null, 'finalized_at' => null, 'people_assessed' => 1, 'people_meeting_min' => 2]);
    }

    public function test_system_view_is_masked_and_the_unit_sees_its_own_numbers(): void
    {
        $period  = $this->period();
        $summary = $this->summary();
        $board   = app(IndicatorBoard::class);
        $own     = $this->item($board->organization($period, $summary->organization_id), 'HPI14');
        $this->assertSame([$summary->people_meeting_min, $summary->people_assessed, $summary->people_count], [$own['numerator'], $own['denominator'], $own['population']]);

        // Mọi dòng hiện và phần còn lại của tổng đều không có ô 1–4 người.
        foreach (['HPI14', 'HPI31'] as $code) {
            $item = $this->item($board->system($period), $code);
            $rows = $this->rows($period, $code, 'gap_summary');
            if ($item['state'] === 'hidden') {
                $this->assertSame([null, null, null, null], [$item['numerator'], $item['denominator'], $item['covered'], $item['coverage']]);
                $this->assertSame([], array_filter(array_column($item['breakdown'], 'value'), fn ($value) => $value !== null));
            } else {
                $this->assertSame($rows->sum('numerator'), $item['numerator']);
            }
        }

        // 100 người của đơn vị khác, đạt cả: tổng hiện hay ẩn đều không suy ra được nhóm dưới 5 của đơn vị này.
        $this->clone($summary, 100, 100);
        $item  = $this->item($board->system($period), 'HPI14');
        $cells = collect($this->rows($period, 'HPI14', 'gap_summary'))->pluck('details.cells');
        $small = fn ($n) => $n > 0 && $n < 5;
        $this->assertSame($small($cells->sum('meeting')) || $small($cells->sum('short')) || $small($cells->sum('unknown')) ? 'hidden' : 'ok', $item['state']);

        $this->as('quan-ly-1')->get(route('backend.indicators.index', ['period' => $period->id]))->assertOk()->assertSee('Toàn đơn vị')->assertSee('tính ở cả hai')->assertDontSee('Người mẫu kho');
    }

    public function test_orders_are_counted_by_the_date_they_are_needed(): void
    {
        $unit  = $this->unit()->id;
        $order = $this->running();
        $order->forceFill(['needed_by' => today()->subDays(3)])->saveQuietly(); // trễ hạn, chưa xong
        $now   = $this->period(-10, 20);
        $later = $this->period(21, 60);
        $mine  = fn (ReportingPeriod $period) => $this->item(app(IndicatorBoard::class)->organization($period, $unit), 'Hoàn thành đơn đào tạo nâng cao');

        $late = $mine($now);
        $this->assertSame([0, 5, 0.0], [$late['numerator'], $late['denominator'], $late['value']]);
        $this->assertStringContainsString('1 đơn quá ngày cần mà chưa xong', implode(' ', $late['notes']));

        // Đơn chờ trả lời, bị từ chối không tính; đơn hủy ghi riêng.
        $before = $this->rows($later, 'DON-DT', 'order_type')->firstWhere('dimension_key', 'upskilling');
        $sent   = $this->place('K1', ['LOI-01' => [2, 3, 1]]);
        $same   = fn () => $this->rows($later, 'DON-DT', 'order_type')->firstWhere('dimension_key', 'upskilling');
        $this->assertEquals($before, $same());
        app(TrainingOrderWriter::class)->cancel($sent->fresh(), 'Đổi kế hoạch', $this->user('quan-ly-1'));
        $this->assertSame([$before->denominator, $before->details['cancelled'] + 1], [$same()->denominator, $same()->details['cancelled']]);

        // Thôi học trước khi hoàn thành: chỉ số lấy số cơ sở khai, chỗ được dùng lại không làm tính trùng.
        foreach ([2, 3, 4] as $number) {
            $this->enroll($order, $this->worker($number));
        }
        $status = fn (int $number, ParticipantStatus $to, ?string $why = null) => app(OrderParticipants::class)->setStatus($order->fresh(), $order->participants()->where('person_id', $this->worker($number)->id)->value('id'), $to, $this->user('quan-ly-1'), $why);
        $status(2, ParticipantStatus::DroppedOut, 'Chuyển ca');
        $this->enroll($order, $this->worker(5));
        foreach ([1, 3, 5] as $number) {
            $status($number, ParticipantStatus::Completed);
        }
        app(TrainingOrderWriter::class)->complete($order->fresh(), 3, $this->user('boi-duong-1'));
        $done = $mine($now);
        $this->assertSame([3, 5, 60.0], [$done['numerator'], $done['denominator'], $done['value']]); // vẫn ở kỳ của ngày cần
        $this->assertStringContainsString('0 người đúng hạn, 3 người sau hạn', implode(' ', $done['notes']));

        // Thôi học ghi sau khi đơn hoàn thành: chỉ người chưa có kết quả; số đã đào tạo và cảnh báo lệch giữ nguyên.
        $status(4, ParticipantStatus::DroppedOut, 'Nghỉ từ buổi ba');
        $this->refuses('đã học xong nên không ghi thôi học được', fn () => $status(1, ParticipantStatus::DroppedOut, 'Nghỉ'));
        $this->assertSame([3, 5], [$mine($now)['numerator'], $mine($now)['denominator']]);
        $this->as('quan-ly-1')->get(route('backend.training-orders.show', $order))->assertOk()->assertDontSee('Hãy kiểm tra lại với cơ sở');

        $order->fresh()->forceFill(['needed_by' => today()])->saveQuietly();
        $this->assertStringContainsString('3 người đúng hạn, 0 người sau hạn', implode(' ', $mine($now)['notes']));
        // Toàn hệ thống: 3 đã đào tạo, 2 còn lại, đều dưới 5.
        $all = $this->item(app(IndicatorBoard::class)->system($now), 'Hoàn thành đơn đào tạo nâng cao');
        $this->assertSame(['hidden', null], [$all['state'], $all['numerator']]);
        $this->assertStringNotContainsString('người đúng hạn', implode(' ', $all['notes']));
    }

    public function test_orders_not_due_yet_are_not_shown_as_zero_percent(): void
    {
        $order  = $this->running();
        $order->forceFill(['needed_by' => today()->addDays(20)])->saveQuietly();
        $period = $this->period(-10, 40);
        $mine   = fn () => $this->item(app(IndicatorBoard::class)->organization($period, $this->unit()->id), 'Hoàn thành đơn đào tạo nâng cao');
        $page   = fn () => $this->as('quan-ly-1')->get(route('backend.indicators.index', ['period' => $period->id]))->assertOk();

        $this->assertSame(['not_due', null, null], [$mine()['state'], $mine()['value'], $mine()['denominator']]);
        $this->assertSame(['Chưa có đơn tới hạn (1 đơn hạn trong kỳ).'], $mine()['notes']);
        $page()->assertSee('Chưa có đơn tới hạn (1 đơn hạn trong kỳ)');

        // Tới đúng ngày cần mà chưa xong thì vào mẫu số, và 0% lúc này là số thật.
        $order->fresh()->forceFill(['needed_by' => today()])->saveQuietly();
        $this->assertSame([0, 5, 0.0], [$mine()['numerator'], $mine()['denominator'], $mine()['value']]);

        // Còn đơn khác chưa tới hạn thì tính trên đơn đã tới hạn và nói rõ đơn còn lại.
        $row = (array) DB::table('training_orders')->where('id', $order->id)->first();
        DB::table('training_orders')->insert([...$row, 'id' => (string) \Illuminate\Support\Str::uuid7(), 'needed_by' => today()->addDays(5)]);
        $this->assertSame([5, true], [$mine()['denominator'], in_array('1 đơn chưa tới hạn, chưa tính vào đây.', $mine()['notes'], true)]);
    }

    public function test_closed_period_reads_what_was_stored(): void
    {
        $period = $this->period();
        $board  = app(IndicatorBoard::class);
        $live   = $board->organization($period, $this->unit()->id);
        $period->submit(User::where('email', 'business_admin@demo.test')->firstOrFail());
        $period->approve(User::where('email', 'regulator@demo.test')->firstOrFail());
        $this->assertSame(IndicatorValue::where('period_id', $period->id)->count(), app(IndicatorCalculator::class)->compute($period)->count());

        $this->travel(5)->seconds();
        $this->newSummary();
        TrainingOrder::where('organization_id', $this->unit()->id)->where('status', 'in_progress')->sole()->forceFill(['quantity' => 50])->saveQuietly();
        $this->assertEquals($live, $board->organization($period->refresh(), $this->unit()->id));
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\TenantContext;
use App\Support\SmallCellGuard;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\GapAnalysis\Models\GapSummary;
use Modules\GapAnalysis\Models\GapSummaryItem;
use Modules\GapAnalysis\Services\GapSummaryTable;
use Tests\BuildsUpskilling;
use Tests\TestCase;

/** Bản tổng hợp khoảng cách: đếm đúng, khóa sau khi chốt, ẩn ô ít người trước khi rời máy chủ. */
class GapSummaryTest extends TestCase
{
    use BuildsUpskilling, DatabaseTransactions;

    public function test_five_columns_and_levels_split_everyone_once(): void
    {
        $summary = $this->summary();
        $this->assertSame([20, 1, true], [$summary->people_count, $summary->version_no, $summary->is_synthetic]);
        $rows = $summary->items()->with('levels')->get()->keyBy(fn ($item) => substr($item->competency_label, 4, 6));
        $this->assertSame(['LOI-01', 'LOI-02', 'LOI-03', 'LOI-05'], $rows->keys()->all()); // LOI-06 không bắt buộc
        $columns = fn (string $code) => array_values($rows[$code]->only(array_values(GapSummaryItem::COLUMNS)));
        $this->assertSame([6, 7, 6, 1, 0], $columns('LOI-01'));
        $this->assertSame([0 => 2, 1 => 4, 2 => 7, 3 => 6, 4 => 0, 5 => 0], $rows['LOI-01']->levelCounts());
        $this->assertSame([18, 0, 0, 1, 1], $columns('LOI-02')); // P17 chưa đủ dữ liệu, P16 cần xác minh lại
        $this->assertSame([18, 0, 0, 2, 0], $columns('LOI-03'));
        $this->assertSame([18, 0, 0, 1, 1], $columns('LOI-05'));
    }

    public function test_finalized_summary_is_locked_and_numbers_must_add_up(): void
    {
        $summary = $this->summary();
        $item    = $summary->items()->firstOrFail();
        $level   = $item->levels()->firstOrFail();
        $blocked = function (string $message, callable $do) {
            try {
                DB::transaction($do);
                $this->fail("CSDL không chặn: {$message}");
            } catch (QueryException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        };
        $blocked('da chot', fn () => DB::table('gap_summaries')->where('id', $summary->id)->update(['people_count' => 21]));
        $blocked('da chot', fn () => DB::table('gap_summary_items')->where('id', $item->id)->update(['target_level' => 4]));
        $blocked('da chot', fn () => DB::table('gap_summary_item_levels')->where('id', $level->id)->update(['people_count' => 9]));
        $blocked('da chot', fn () => $item->levels()->create(['level_value' => 9, 'people_count' => 1]));

        $draft = GapSummary::create($summary->only(['organization_id', 'job_position_id', 'role_profile_id', 'framework_version_id', 'created_by']) + ['version_no' => 9, 'people_count' => 5]);
        $row   = ['competency_id' => $item->competency_id, 'competency_label' => 'x', 'min_level' => 2, 'target_level' => 3, 'people_count' => 5, 'meets_target' => 5, 'at_min_below_target' => 0, 'below_min' => 0, 'insufficient_data' => 0, 'needs_reverification' => 0];
        $blocked('gap_summary_items_partition', fn () => $draft->items()->create(['below_min' => 1] + $row));
        $blocked('gap_summaries_synthetic_only', fn () => DB::table('gap_summaries')->where('id', $draft->id)->update(['is_synthetic' => false]));
        $finalize = fn () => $draft->forceFill(['status' => 'finalized', 'finalized_by' => $draft->created_by, 'finalized_at' => now()])->save();
        $blocked('khong khop', $finalize); // chưa có dòng nào
        $draft = $draft->fresh();
        $new   = $draft->items()->create($row);
        $new->levels()->create(['level_value' => 2, 'people_count' => 5]);
        $blocked('khong khop', $finalize); // năm người ở L2 nhưng cột ghi đạt mục tiêu L3

        // Khung thật (không phải MAU-) thì bản đã chốt cũng không xóa được.
        DB::table('competency_frameworks')->where('id', $summary->framework_version_id)->update(['code' => 'THU-KHUNG']);
        $blocked('da chot', fn () => DB::table('gap_summaries')->where('id', $summary->id)->delete());
        $blocked('da chot', fn () => DB::table('gap_summary_items')->where('id', $item->id)->delete());
    }

    public function test_hidden_numbers_never_leave_the_server(): void
    {
        $summary = $this->summary();
        $admin   = User::where('email', 'super-admin@system.local')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        foreach (['quan-ly-1' => $this->user('quan-ly-1'), 'super-admin' => $admin] as $user) {
            TenantContext::flush();
            $json = $this->actingAs($user)->getJson(route('backend.api.gap-summaries.show', $summary))->assertOk()->json();
            $rows = collect($json['rows'])->keyBy(fn ($row) => substr($row['competency'], 4, 6));
            $this->assertSame(20, $json['people']);
            // Một người thiếu dữ liệu: ẩn ô đó và ẩn thêm ô nhỏ nhất kế tiếp để không lấy 20 trừ ra.
            $this->assertSame(['meets_target' => null, 'at_min_below_target' => 7, 'below_min' => 6, 'insufficient_data' => null, 'needs_reverification' => 0], $rows['LOI-01']['columns']);
            // Cột "đạt" đã ẩn thì cấp L3–L5 cũng ẩn; cột "dưới tối thiểu" hiện 6 nhưng hai nhóm 2 và 4 người bên trong thì ẩn.
            $this->assertSame([null, null, 7, null, null, null], array_values($rows['LOI-01']['levels']));
            $this->assertNull($rows['LOI-02']['columns']['meets_target']); // 18 lộ ra thì 1 + 1 cũng lộ
            $this->assertArrayNotHasKey('masked_values', $json);
        }
        // Ô ẩn phải hiện là ô ẩn, không thành số 0.
        $masked = app(GapSummaryTable::class)->published($summary);
        $hidden = collect($masked['rows'])->flatMap(fn ($row) => [...array_values($row['columns']), ...array_values(array_filter($row['levels'], fn ($level) => $row['columns'][match (true) {
            $level < $row['min_level'] => 'below_min', $level < $row['target_level'] => 'at_min_below_target', default => 'meets_target',
        }] !== null, ARRAY_FILTER_USE_KEY))])->filter(fn ($value) => $value === null)->count(); // cột đã ẩn thì trang không kê từng cấp của cột đó
        $this->assertSame([null, 0], [$masked['rows'][0]['columns']['meets_target'], $masked['rows'][1]['needs']]);
        $this->assertSame($hidden, substr_count($this->actingAs($admin)->get(route('backend.gap-summaries.show', $summary))->getContent(), 'Ẩn vì ít người'));
        $this->actingAs($admin)->get(route('backend.gap-summaries.show', $summary))->assertOk()->assertDontSee('Còn đặt được')->assertSee('Ẩn vì ít người')
            ->assertViewHas('table', fn ($table) => $table['masked'] && $table === app(GapSummaryTable::class)->published($summary))->assertViewHas('quotas', null);

        $this->get(route('backend.gap-summaries.index'))->assertOk()->assertSee(route('backend.gap-summaries.show', $summary))->assertDontSee('13 người')->assertDontSee('Lập bản');

        $this->as('quan-ly-1')->get(route('backend.gap-summaries.show', $summary))->assertOk()->assertSee('Còn đặt được');
        $this->get(route('backend.gap-summaries.index'))->assertOk()->assertSee('13 người');
        $this->as('quan-ly-2')->get(route('backend.gap-summaries.show', $summary))->assertNotFound();
        $this->getJson(route('backend.api.gap-summaries.show', $summary))->assertNotFound();
        foreach (['P01', 'chuyen-gia', 'boi-duong-1'] as $key) {
            $this->as($key)->get(route('backend.gap-summaries.index'))->assertForbidden();
        }
    }

    /** Lấy bản sau trừ bản trước không được ra nhóm ít người. */
    public function test_a_small_change_between_two_versions_is_hidden(): void
    {
        $form = $this->assignWorker(8);
        app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData($this->criterion('LOI-01', 2), 3, false, justification_reason: 'x'));
        foreach (['LOI-02', 'LOI-03', 'LOI-05'] as $code) {
            app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData($this->criterion($code, 3), 3, false, justification_reason: 'x'));
        }
        app(SubmitAppraisalFormAction::class)->handle($form->fresh());
        app(CompleteAppraisalFormAction::class)->handle($form->fresh());

        [$old, $new] = [$this->summary(), $this->newSummary()];
        $this->assertSame([7, 6], array_values($old->items()->first()->only(['at_min_below_target', 'below_min'])));
        $this->assertSame([8, 5], array_values($new->items()->first()->only(['at_min_below_target', 'below_min'])));
        $table = app(GapSummaryTable::class);
        $this->assertSame([7, 6], array_values(array_intersect_key($table->published($old)['rows'][0]['columns'], ['at_min_below_target' => 1, 'below_min' => 1])));
        $columns = $table->published($new)['rows'][0]['columns'];
        $this->assertNull($columns['at_min_below_target']);
        $this->assertNull($columns['below_min']);
        $this->assertNull($table->published($new)['rows'][0]['levels'][2]);
    }

    public function test_guard_hides_enough_to_stop_subtraction(): void
    {
        $this->assertSame(['a' => null, 'b' => null, 'c' => 9, 'd' => 0], SmallCellGuard::protect(['a' => 2, 'b' => 6, 'c' => 9, 'd' => 0], 5));
        $this->assertSame(['a' => null, 'b' => null, 'c' => 9], SmallCellGuard::protect(['a' => 7, 'b' => 8, 'c' => 9], 5, ['a']));
        $this->assertSame([10, 20], SmallCellGuard::protect([10, 20], 5));

        // Thử mọi tổ hợp nhỏ: phần bị ẩn luôn có từ hai ô và từ 5 người trở lên, trừ khi cả bảng dưới 5 người.
        foreach (range(0, 6 ** 4 - 1) as $n) {
            $cells  = array_map(fn ($i) => intdiv($n, 6 ** $i) % 6 * 2, range(0, 3));
            $hidden = array_filter($cells, fn ($i) => SmallCellGuard::protect($cells, 5)[$i] === null, ARRAY_FILTER_USE_KEY);
            if ($hidden !== [] && count(array_filter($cells)) > 1 && array_sum($cells) >= 5) {
                $this->assertTrue(count($hidden) >= 2 && array_sum($hidden) >= 5, json_encode($cells));
            }
        }
    }

    public function test_screen_builds_finalizes_and_logs_without_numbers(): void
    {
        $this->as('quan-ly-1')->get(route('backend.gap-summaries.index'))->assertOk()->assertSee('Lập bản tổng hợp');
        $this->get('/dashboard/gap-summaries?page[]=x')->assertOk();
        $this->post(route('backend.gap-summaries.store'), ['job_position_id' => $this->position('LOI-VT-02')->id])->assertSessionHasNoErrors();
        $draft = GapSummary::where('job_position_id', $this->position('LOI-VT-02')->id)->sole();
        $this->assertSame(['draft', 2], [$draft->status, $draft->people_count]); // P13 không đồng ý, P14 đã rút
        $this->getJson(route('backend.api.gap-summaries.show', $draft))->assertNotFound();
        $this->post(route('backend.gap-summaries.store'), ['job_position_id' => $this->position('LOI-VT-02')->id])->assertSessionHasErrors();
        $this->get(route('backend.gap-summaries.index'))->assertSee('Xem và chốt');
        $this->get(route('backend.gap-summaries.show', $draft))->assertOk()->assertSee('Chốt bản này')->assertDontSee('Còn đặt được');
        $this->post(route('backend.gap-summaries.finalize', $draft))->assertSessionHasNoErrors();
        $this->delete(route('backend.gap-summaries.destroy', $draft))->assertSessionHasErrors();

        // Cả bảng dưới 5 người thì ẩn hết, kể cả tổng.
        $masked = app(GapSummaryTable::class)->published($draft->fresh());
        $this->assertNull($masked['people']);
        $this->assertSame([null], collect($masked['rows'])->flatMap(fn ($row) => [...$row['columns'], ...$row['levels']])->unique()->values()->all());

        $log = ActivityLog::where('action', 'gap_summary.finalized')->latest('id')->with('contexts')->firstOrFail();
        $this->assertStringNotContainsString('people', $log->toJson());
    }

    private function assignWorker(int $number): AppraisalForm
    {
        $cycle = AppraisalCycle::where('organization_id', $this->unit()->id)->where('name', 'Đợt mẫu lần 2')->firstOrFail();

        return app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData($this->worker($number)->id, $this->user('quan-ly-1')->person->id,
            $this->summary()->role_profile_id, 'manager', $this->summary()->framework_version_id, $cycle->end_date->format('Y-m-d')))->form->fresh();
    }
}

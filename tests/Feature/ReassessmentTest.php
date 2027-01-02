<?php

namespace Tests\Feature;

use App\Enums\ParticipantStatus;
use App\Models\Person;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Services\OrderParticipants;
use App\Services\TrainingOrderWriter;
use App\Services\UpskillingOrders;
use App\Support\TwinConsent;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Actions\VoidAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Evidence\Models\EvidenceVerification;
use Modules\GapAnalysis\Services\GapSummaryTable;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsUpskilling;
use Tests\TestCase;

/** Học viên, đợt đánh giá lại sau đào tạo, và hủy phiếu thì quay về kết quả trước (A6). */
class ReassessmentTest extends TestCase
{
    use BuildsUpskilling, DatabaseTransactions;

    public function test_who_can_join_an_order(): void
    {
        $order = $this->running(); // LOI-01 từ chưa đạt L1 tới L3, 5 người, đã có 2
        $this->refuses('đã có trong đơn', fn () => $this->enroll($order, $this->worker(1)));
        $this->refuses('đang ở Thành thạo (3/5)', fn () => $this->enroll($order, $this->person('P01')));
        $this->refuses('chưa có kết quả dùng được', fn () => $this->enroll($order, $this->person('P17')));
        $this->refuses('không giữ vị trí', fn () => $this->enroll($order, $this->person('P03')));
        $this->enroll($order, $this->person('P05'));
        $this->enroll($order, $this->worker(2));
        $this->enroll($order, $this->worker(3));
        $this->refuses('đã gắn đủ', fn () => $this->enroll($order, $this->worker(4)));
        $this->assertSame([0, 1, 2, 2, 2], $order->participants()->with('lines')->get()->map(fn ($row) => $row->lines->sole()->level_at_enrolment)->sort()->values()->all());

        // Hai năng lực, mỗi dòng 1 người: người thứ hai vào đơn được nhưng không quá số của dòng.
        $second = $this->accepted($this->place('K1', ['LOI-01' => [2, 3, 2]]));
        $this->refuses('đang học ở đơn khác', fn () => $this->enroll($second, $this->worker(2)));
        $this->enroll($second, $this->worker(4));
        DB::table('training_order_competencies')->where('training_order_id', $second->id)->update(['quantity' => 1]);
        $this->refuses('đơn chỉ đặt 1 người', fn () => $this->enroll($second, $this->worker(5)));

        $withdrawn = $this->worker(6);
        $this->withdraw($withdrawn);
        $this->refusesConsent('chưa đồng ý', fn () => $this->enroll($second, $withdrawn));
        $this->as('quan-ly-1')->get(route('backend.training-orders.show', $second))->assertOk()->assertSee('Người mẫu kho 05')->assertDontSee('Người mẫu kho 06');
    }

    public function test_reassessment_only_covers_finished_learners_and_learned_competencies(): void
    {
        $order = $this->running();
        foreach ([2, 3, 4] as $number) {
            $this->enroll($order, $this->worker($number));
        }
        $this->outcome($order, [1 => 'completed', 2 => 'completed', 3 => 'not_passed', 4 => 'dropped_out', 8 => 'completed']);
        $this->refuses('ghi hoàn thành rồi mới', fn () => $this->reassess($order));
        app(TrainingOrderWriter::class)->complete($order->fresh(), 3, $this->user('boi-duong-1'));
        $this->assertSame([['2.00', 2]], $this->levels(1)); // học xong không tự nâng cấp
        $this->withdraw($this->worker(2));
        $this->as('quan-ly-1')->get(route('backend.training-orders.show', $order))->assertOk()->assertSee('Học viên đã rút đồng ý')->assertDontSee('Người mẫu kho 02');
        $this->refuses('Người chấm phải khác', fn () => $this->reassess($order, $this->worker(1)->id));

        $this->post(route('backend.training-orders.reassess', $order), ['assessor_person_id' => $this->user('quan-ly-1')->person->id, 'method' => 'manager'])->assertSessionHasNoErrors();
        $cycle = AppraisalCycle::where('training_order_id', $order->id)->sole();
        $this->assertEqualsCanonicalizing([$this->worker(1)->id, $this->worker(8)->id], $cycle->assignments()->pluck('subject_person_id')->all());
        $this->refuses('đã có đợt đánh giá lại', fn () => $this->reassess($order));
        $this->refuses('đã có đợt đánh giá lại', fn () => $this->outcome($order, [3 => 'completed']));

        $this->refuses('không thêm phân công được', fn () => app(StoreAppraisalAssignmentAction::class)->handle($cycle, new StoreAppraisalAssignmentData($this->worker(5)->id, $this->user('quan-ly-1')->person->id,
            $order->gapSummary->role_profile_id, 'manager', $order->gapSummary->framework_version_id, $cycle->end_date->format('Y-m-d'))));

        // Rút đồng ý sau khi lập đợt: trang đợt không còn tên.
        $this->withdraw($this->worker(8));
        $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk()->assertSee('Học viên đã rút đồng ý')->assertSee('Người mẫu kho 01')->assertDontSee('Người mẫu kho 08');

        $form = $this->formOf($cycle, $this->worker(1));
        $page = $this->get(route('backend.appraisal-forms.show', $form))->assertOk()->assertSee('0/1 năng lực đã học');
        $this->assertSame(['MAU-LOI-01'], $page->viewData('checklist')->pluck('role_profile_competency.competency.code')->all());
        $this->refuses('chỉ chấm các năng lực đã học', fn () => $this->score($form, 'LOI-02', 3));
        $this->refuses('1 năng lực bắt buộc chưa được chấm', fn () => app(SubmitAppraisalFormAction::class)->handle($form));
    }

    public function test_a_learner_who_left_is_kept_and_the_seat_is_reused(): void
    {
        $order = $this->running(); // 5 chỗ, đã có kho 01 và kho 08
        foreach ([2, 3, 4] as $number) {
            $this->enroll($order, $this->worker($number));
        }
        $this->refuses('đã gắn đủ', fn () => $this->enroll($order, $this->worker(5)));
        $row  = $order->participants()->where('person_id', $this->worker(2)->id)->sole();
        $url  = route('backend.training-orders.participants.update', [$order, $row]);
        $this->as('quan-ly-1')->put($url, ['status' => 'dropped_out', 'note' => ' '])->assertSessionHasErrors();
        $this->put($url, ['status' => 'dropped_out', 'note' => 'Chuyển sang ca đêm'])->assertSessionHasNoErrors();
        $this->delete($url)->assertStatus(405); // không còn đường xóa học viên

        $kept = $row->fresh();
        $this->assertSame(['dropped_out', 'Chuyển sang ca đêm', 1], [$kept->status->value, $kept->dropped_reason, $kept->lines()->count()]);
        $this->assertNotNull($kept->dropped_at);
        $this->assertDatabaseHas('activity_log', ['action' => 'training_participant.status_changed', 'subject_id' => $row->id]);
        $this->get(route('backend.training-orders.show', $order))->assertSee('Học viên (4/5)')->assertSee('1 đã thôi học')->assertSee('Chuyển sang ca đêm');

        $this->enroll($order, $this->worker(5));
        $this->assertSame([6, 5], [$order->participants()->count(), $order->participants()->seated()->count()]); // sáu dòng, năm chỗ
        $this->refuses('đã gắn đủ', fn () => $this->enroll($order, $this->worker(6)));
        $this->refuses('đã thôi học ở đơn này', fn () => $this->enroll($order, $this->worker(2)));
        $this->refuses('không đổi kết quả nữa', fn () => $this->outcome($order, [2 => 'completed']));

        // Người thôi học không được đếm vào người hoàn thành, và học được ở đơn khác.
        $this->outcome($order, [1 => 'completed', 3 => 'completed', 4 => 'completed', 5 => 'completed', 8 => 'completed']);
        app(TrainingOrderWriter::class)->complete($order->fresh(), 5, $this->user('boi-duong-1'));
        $this->get(route('backend.training-orders.show', $order))->assertDontSee('Hãy kiểm tra lại với cơ sở');
        $this->assertCount(5, app(OrderParticipants::class)->eligible($order->fresh()));
        $this->enroll($this->accepted($this->place('K1', ['LOI-01' => [2, 3, 1]])), $this->worker(2));

        $this->expectExceptionMessageMatches('/training_order_participants_dropped/');
        DB::table('training_order_participants')->where('id', $row->id)->update(['dropped_reason' => null]);
    }

    /** HPI14 và HPI31 tính trên mọi năng lực bắt buộc: chấm lại một năng lực không được làm trống các năng lực khác. */
    public function test_other_competencies_keep_their_level_and_quota_is_released(): void
    {
        $this->finishAndRaise([1, 8]); // kho 01 từ L2, kho 08 từ chưa đạt L1, đều lên L3
        $this->assertSame([['2.00', 2], ['3.00', 3]], $this->levels(1));
        foreach (['LOI-02', 'LOI-03', 'LOI-05', 'LOI-06'] as $code) {
            $this->assertCount(1, $this->levels(1, $code)); // không có bản chụp mới nào
            $this->assertNotNull($this->levels(1, $code)[0][1]);
        }

        $old    = $this->summary();
        $orders = app(UpskillingOrders::class);
        $this->assertSame(['needs' => 13, 'open' => 2, 'trained' => 0, 'left' => 11], $orders->quotas($old)[$this->competency('LOI-01')]); // đủ hai người đã đánh giá lại
        // Hạn mức của bản cũ đã nới ra trong khi trần vẫn đếm hai người này, nên không cho đặt thêm theo bản cũ.
        $this->assertStringContainsString('kết quả đánh giá mới hơn', $orders->staleReason($old));
        $this->refuses('Lập và chốt bản tổng hợp mới', fn () => $this->place('K1', ['LOI-01' => [0, 3, 1]]));
        $this->as('quan-ly-1')->get(route('backend.gap-summaries.show', $old))->assertSee('Lập bản tổng hợp mới')->assertDontSee('Đặt đào tạo nâng cao')->assertDontSee('Còn đặt được');
        $this->get(route('backend.training-orders.upskilling.create', ['summary' => $old->id]))->assertRedirect(route('backend.gap-summaries.show', $old));
        $open = TrainingOrder::where('organization_id', $this->unit()->id)->where('status', 'sent')->sole();
        $this->accepted($open); // đơn lập từ trước vẫn đi tiếp
        $this->assertSame('accepted', $open->fresh()->status->value);

        $this->travel(5)->seconds();
        $rows = fn ($summary) => collect(app(GapSummaryTable::class)->for($summary, $this->user('quan-ly-1'))['rows'])->mapWithKeys(fn ($row) => [substr($row['competency'], 4, 6) => array_values($row['columns'])]);
        [$before, $new] = [$rows($old), $this->newSummary()];
        $after = $rows($new);
        $this->assertSame([[6, 7, 6, 1, 0], [8, 6, 5, 1, 0]], [$before['LOI-01'], $after['LOI-01']]);
        $this->assertSame($before->except('LOI-01')->all(), $after->except('LOI-01')->all());
        $this->assertNull($orders->staleReason($new));
        $this->place('K1', ['LOI-01' => [0, 3, 1]]);

        // HPI14: người đã có kết quả ở mọi năng lực bắt buộc và đều từ mức tối thiểu trở lên. HPI31: phần còn thiếu trên tổng mục tiêu.
        [$hpi14, $hpi31] = $this->indicators();
        $this->assertSame([11, 16], $hpi14); // trước đào tạo là 10/16, kho 08 vừa đạt mức tối thiểu
        $this->assertSame([17, 192], $hpi31); // trước đào tạo thiếu 21 bậc
    }

    public function test_voiding_the_only_new_form_returns_to_the_previous_result(): void
    {
        $order = $this->finishAndRaise([1]);
        $form  = $this->formOf($order->cycle, $this->worker(1));
        app(VoidAppraisalFormAction::class)->handle($form->fresh());
        $this->assertSame([['2.00', 2], ['3.00', 3], ['2.00', 2]], $this->levels(1));
        $node = $this->nodeOf(1);
        $this->assertSame([$node->currentSnapshot->id, 1], [$node->snapshots()->where('version_number', 3)->value('id'), $node->snapshots()->where('status', 'active')->count()]);
        $this->assertTrue(app(VerifySnapshotHashAction::class)->handle($node->currentSnapshot));
        $this->assertSame(1, app(UpskillingOrders::class)->quotas($this->summary())[$this->competency('LOI-01')]['trained']); // kết quả quay về không phải kết quả đánh giá lại

        // P02 có hai phiếu ở T1: hủy một thì tính lại trong đợt, hủy nốt mới quay về T0.
        $t0    = $this->history('P02', 'LOI-01')[1]; // sau khi cả hai phiếu T0 đã chốt
        $forms = AppraisalForm::where('status', 'completed')->whereHas('assignment', fn ($q) => $q->where('subject_person_id', $this->person('P02')->id)->whereRelation('cycle', 'name', 'Đợt mẫu lần 2'))->with('assignment.cycle')->get();
        $this->assertCount(2, $forms);
        app(VoidAppraisalFormAction::class)->handle($forms[0]);
        $this->assertSame(['3.00', 3], last($this->history('P02', 'LOI-01')));
        app(VoidAppraisalFormAction::class)->handle($forms[1]);
        $this->assertSame($t0, last($this->history('P02', 'LOI-01')));

        // Hủy nốt phiếu T0 thì không còn gì để quay về.
        $first = AppraisalForm::where('status', 'completed')->whereHas('assignment', fn ($q) => $q->where('subject_person_id', $this->worker(1)->id))->sole();
        app(VoidAppraisalFormAction::class)->handle($first);
        $this->assertSame([null, null], last($this->levels(1)));
    }

    public function test_an_unusable_previous_result_is_not_restored(): void
    {
        // P01: LOI-01 ở T0 viện dẫn một minh chứng. Chấm thêm T1 rồi hủy, trong từng tình huống của minh chứng đó.
        $verification = fn () => EvidenceVerification::whereHas('evidence', fn ($q) => $q->where('person_id', $this->person('P01')->id))->sole();
        $cases = [
            'còn hạn'   => [fn () => $verification()->forceFill(['expiry_date' => today()])->saveQuietly(), 3],
            'hết hạn'   => [fn () => $verification()->forceFill(['expiry_date' => today()->subDay()])->saveQuietly(), null],
            'thu hồi'   => [fn () => $verification()->forceFill(['expiry_date' => null, 'verification_status' => 'revoked'])->saveQuietly(), null],
            'bỏ ánh xạ' => [function () use ($verification) {
                $verification()->forceFill(['verification_status' => 'verified'])->saveQuietly();
                DB::table('evidence_criterion_mappings')->where('evidence_id', $verification()->evidence_id)->update(['status' => 'rejected']);
            }, null],
        ];
        foreach ($cases as $name => [$prepare, $expected]) {
            DB::beginTransaction();
            $form = $this->assign('P01', 'T1')->form->fresh();
            foreach (['LOI-01', 'LOI-02', 'LOI-03', 'LOI-05'] as $code) {
                $this->score($form, $code, 2);
            }
            app(SubmitAppraisalFormAction::class)->handle($form->fresh());
            app(CompleteAppraisalFormAction::class)->handle($form->fresh());
            $prepare();
            app(VoidAppraisalFormAction::class)->handle($form->fresh());
            $this->assertSame($expected, last($this->history('P01', 'LOI-01'))[1], $name);
            $this->assertSame(3, last($this->history('P01', 'LOI-02'))[1], "{$name}: năng lực khác không viện dẫn minh chứng đó");
            DB::rollBack();
        }

        // T0 đang mang cờ cần xác minh lại (P16) và người đã rút đồng ý (P14) thì cũng không quay về.
        $form = $this->assign('P16', 'T1')->form->fresh();
        foreach (['LOI-01', 'LOI-02', 'LOI-03', 'LOI-05'] as $code) {
            $this->score($form, $code, 3);
        }
        app(SubmitAppraisalFormAction::class)->handle($form->fresh());
        app(CompleteAppraisalFormAction::class)->handle($form->fresh());
        app(VoidAppraisalFormAction::class)->handle($form->fresh());
        $this->assertSame([null, 3], [last($this->history('P16', 'LOI-02'))[1], last($this->history('P16', 'LOI-01'))[1]]);

        $order = $this->finishAndRaise([1]);
        $this->withdraw($this->worker(1));
        app(VoidAppraisalFormAction::class)->handle($this->formOf($order->cycle, $this->worker(1)));
        $this->assertSame([null, null], last($this->levels(1)));
    }

    // ── Hỗ trợ ──────────────────────────────────────────────────────────

    /** Các người này học xong và được chấm L3 ở LOI-01. Đơn mẫu đã có sẵn kho 01 và kho 08. */
    private function finishAndRaise(array $numbers): TrainingOrder
    {
        $this->travel(5)->seconds(); // giờ trong CSDL tính tới giây, đánh giá lại phải sau mốc chốt
        $order = $this->running();
        $this->outcome($order, array_fill_keys($numbers, 'completed') + [1 => 'dropped_out', 8 => 'dropped_out']);
        app(TrainingOrderWriter::class)->complete($order->fresh(), count($numbers), $this->user('boi-duong-1'));
        $cycle = $this->reassess($order);
        foreach ($numbers as $number) {
            $form = $this->formOf($cycle, $this->worker($number));
            $this->score($form, 'LOI-01', 3);
            app(SubmitAppraisalFormAction::class)->handle($form->fresh());
            app(CompleteAppraisalFormAction::class)->handle($form->fresh());
        }

        return $order->fresh();
    }

    private function accepted(TrainingOrder $order): TrainingOrder
    {
        app(TrainingOrderWriter::class)->accept($order, null, User::where('organization_id', $order->provider_id)->firstOrFail());

        return $order->fresh();
    }

    private function outcome(TrainingOrder $order, array $statuses): void
    {
        foreach ($statuses as $number => $status) {
            app(OrderParticipants::class)->setStatus($order->fresh(), $order->participants()->where('person_id', $this->worker($number)->id)->sole()->id, ParticipantStatus::from($status), $this->user('quan-ly-1'), $status === 'dropped_out' ? 'Chuyển ca' : null);
        }
    }

    private function reassess(TrainingOrder $order, ?string $assessor = null): AppraisalCycle
    {
        return app(OrderParticipants::class)->reassess($order->fresh(), $assessor ?? $this->user('quan-ly-1')->person->id, AssessmentMethod::Manager, $this->user('quan-ly-1'));
    }

    private function formOf(AppraisalCycle $cycle, Person $person): AppraisalForm
    {
        return AppraisalForm::whereHas('assignment', fn ($q) => $q->where('cycle_id', $cycle->id)->where('subject_person_id', $person->id))->sole();
    }

    private function score(AppraisalForm $form, string $code, int $level): void
    {
        app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData($this->criterion($code, $level), 3, false, justification_reason: 'x'));
    }

    private function withdraw(Person $person): void
    {
        $person->consents()->active()->where('organization_id', $this->unit()->id)->sole()->withdraw($this->user('quan-ly-1'), reference: 'x');
        $this->assertFalse(TwinConsent::allows($person->id, $this->unit()->id));
    }

    private function nodeOf(int $number, string $code = 'LOI-01'): TwinStateNode
    {
        return TwinStateNode::where('person_id', $this->worker($number)->id)->where('competency_id', $this->competency($code))->sole();
    }

    private function levels(int $number, string $code = 'LOI-01'): array
    {
        return $this->nodeOf($number, $code)->snapshots()->with('proficiencyLevel')->orderBy('version_number')->get()->map(fn ($s) => [$s->numeric_score, $s->levelValue()])->all();
    }

    /** @return array{0: array{0: int, 1: int}, 1: array{0: int, 1: int}} tử số, mẫu số của HPI14 và HPI31 trên người có đủ kết quả */
    private function indicators(): array
    {
        $people = DB::table('gap_analyses')->where('role_profile_id', $this->summary()->role_profile_id)->where('status', 'draft')->pluck('id');
        $rows   = DB::table('gap_analysis_items as i')->join('role_profile_competencies as r', 'r.id', '=', 'i.role_profile_competency_id')->whereIn('i.gap_analysis_id', $people)->get(['i.gap_analysis_id', 'i.gap_category', 'i.numeric_gap', 'r.target_level'])->groupBy('gap_analysis_id');
        $full   = $rows->filter(fn ($items) => $items->whereIn('gap_category', ['insufficient_data', 'expired'])->isEmpty());

        return [[$full->filter(fn ($items) => $items->where('gap_category', 'unmet')->isEmpty())->count(), $full->count()], [(int) $full->flatten()->sum(fn ($item) => max(0, $item->numeric_gap)), (int) $full->flatten()->sum('target_level')]];
    }
}

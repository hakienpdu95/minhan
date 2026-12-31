<?php

namespace Tests\Feature;

use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\Navigation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\DestroyAppraisalAssignmentAction;
use Modules\Appraisal\Actions\DestroyAppraisalCycleAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Actions\VoidAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AssessmentMethod;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixHandler;
use Modules\Appraisal\Queries\GetSubjectCycleScoreMatrixQuery;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyDomain;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\Evidence\Actions\DestroyEvidenceAction;
use Modules\Evidence\Actions\DestroyEvidenceCriterionMappingAction;
use Modules\Evidence\Actions\UpdateEvidenceCriterionMappingStatusAction;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Actions\WithdrawEvidenceAction;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Models\EvidenceSource;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\Organization\Services\MembershipSyncService;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RulesEngine\Engine\RuleExecutor;
use Modules\RulesEngine\Enums\RuleTemplateCode;
use Modules\RulesEngine\Models\ScoringRuleFamily;
use Modules\RulesEngine\Models\ScoringRuleVersion;
use Modules\Twin\Actions\VerifySnapshotHashAction;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Chuỗi minh chứng → đánh giá → Bản sao số → khoảng cách. Chạy trên DB dev, chỉ rollback bằng transaction. */
class CompetencyScoringTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private Organization $org;

    private Person $subject;

    private array $assessors;

    private array $criteria;

    private Competency $competency;

    private CompetencyFramework $framework;

    private RoleProfile $profile;

    private AppraisalCycle $cycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org        = Organization::create(['name' => 'Tổ chức thử chấm điểm', 'slug' => 'test-cham-diem'])->markSynthetic();
        $this->subject    = Person::create(['full_name' => 'Người được chấm'])->markSynthetic();
        $this->assessors  = array_map(fn ($n) => Person::create(['full_name' => "Người chấm {$n}"])->markSynthetic(), [1, 2, 3]);
        foreach ([$this->subject, ...$this->assessors] as $person) {
            Membership::create(['person_id' => $person->id, 'organization_id' => $this->org->id, 'role_id' => Membership::value('role_id'), 'effective_from' => now()->subDay(), 'status' => 'active']);
            $this->twinConsent($person, $this->org);
        }
        $this->competency = CompetencyDomain::create(['code' => 'T-D', 'name' => 'T'])->competencies()->create(['code' => 'T-C', 'name' => 'Năng lực thử']);
        [$this->framework, $this->criteria] = $this->framework('T-F', $this->competency, $this->rule('simple_average'));

        $position      = JobPosition::create(['organization_id' => $this->org->id, 'job_category_id' => JobCategory::where('code', '2511')->value('id'), 'code' => 'T-P', 'name' => 'T', 'sector_type' => 'private_sector', 'status' => 'active']);
        $this->profile = RoleProfile::create(['organization_id' => $this->org->id, 'job_position_id' => $position->id, 'status' => 'active', 'effective_from' => now()]);
        $this->profile->competencies()->create(['competency_id' => $this->competency->id, 'competency_label' => 'T', 'min_level' => 3, 'target_level' => 4, 'is_mandatory' => true]);
        $this->cycle = AppraisalCycle::create(['organization_id' => $this->org->id, 'name' => 'T', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 'active']);
    }

    private function rule(string $template, array $weights = [], string $status = 'active'): ScoringRuleVersion
    {
        $rule = ScoringRuleFamily::create(['code' => uniqid('T-R'), 'name' => 'T'])->versions()->create(['version_number' => 'v1.0', 'rule_template_code' => $template, 'status' => $status, 'effective_from' => now()->subDay()]);
        foreach ($weights as $source => $value) {
            $rule->definitions()->create(['variable_code' => "w_{$source}", 'variable_name' => 'T', 'data_type' => 'decimal', 'is_required' => true, 'value' => $value]);
        }

        return $rule;
    }

    private function framework(string $code, Competency $competency, ?ScoringRuleVersion $rule, string $status = 'active'): array
    {
        $version = $competency->versions()->create(['version_number' => $code, 'name' => 'T', 'definition' => 'T', 'status' => 'active']);
        foreach (range(1, 5) as $value) {
            $criteria[$value] = $version->proficiencyLevels()->create(['level_value' => $value, 'level_code' => "L{$value}", 'general_behavior' => 'T', 'autonomy_responsibility' => 'T'])
                ->criteria()->create(['description' => "Tiêu chí {$value}", 'is_critical' => true, 'sort_order' => 1]);
        }
        $framework = CompetencyFramework::create(['code' => $code, 'name' => 'T', 'version' => 'v1', 'status' => 'draft', 'effective_from' => now(), 'scoring_rule_version_id' => $rule?->id]);
        $framework->frameworkCompetencies()->create(['competency_version_id' => $version->id]);
        $status === 'draft' || $framework->update(['status' => $status]);

        return [$framework, $criteria];
    }

    /** Khung đã hiệu lực không đổi quy tắc được, nên lập khung khác với quy tắc cần thử. */
    private function useRule(?ScoringRuleVersion $rule): void
    {
        [$this->framework, $this->criteria] = $this->framework(uniqid('T-F'), $this->competency, $rule);
    }

    private function form(string $method, ?Person $assessor = null, ?CompetencyFramework $framework = null): AppraisalForm
    {
        return app(StoreAppraisalAssignmentAction::class)->handle($this->cycle, new StoreAppraisalAssignmentData(
            $this->subject->id, ($assessor ?? $this->subject)->id, $this->profile->id, $method, ($framework ?? $this->framework)->id, now()->addDay()->format('Y-m-d'),
        ))->form->fresh();
    }

    private function answer(AppraisalForm $form, ?int $level, array $mappings = [], ?array $criteria = null): void
    {
        app(StoreAppraisalCriterionResultAction::class)->handle($form, new StoreAppraisalCriterionResultData(
            criterion_id: ($criteria ?? $this->criteria)[$level ?? 1]->id, confidence_level: 3, is_insufficient_data: $level === null, assessor_notes: null, mapping_ids: $mappings, justification_reason: 'Quan sát trực tiếp',
        ));
    }

    private function complete(AppraisalForm $form, ?int $level, array $mappings = [], ?array $criteria = null): AppraisalForm
    {
        $this->answer($form, $level, $mappings, $criteria);
        app(SubmitAppraisalFormAction::class)->handle($form->fresh());

        return app(CompleteAppraisalFormAction::class)->handle($form->fresh())->fresh();
    }

    private function mapping(?string $status, ?Person $owner = null, int $level = 3): EvidenceCriterionMapping
    {
        $owner  ??= $this->subject;
        $evidence = Evidence::create(['person_id' => $owner->id, 'organization_id' => $this->org->id, 'title' => 'Minh chứng thử', 'evidence_category' => 'certificate', 'intake_status' => 'format_checked', 'received_at' => now(),
            'evidence_source_id' => EvidenceSource::create(['source_category' => 'self_declared', 'provider_person_id' => $owner->id])->id]);
        $status && $this->verify($evidence, $status);

        return EvidenceCriterionMapping::create(['evidence_id' => $evidence->id, 'criterion_id' => $this->criteria[$level]->id, 'mapping_source' => 'manual', 'status' => 'confirmed']);
    }

    private function verify(Evidence $evidence, string $status): void
    {
        app(VerifyEvidenceAction::class)->handle($evidence->fresh(), $this->assessors[2], User::firstOrFail(), new VerifyEvidenceData(verification_status: $status, verification_method: 'manual_review'));
    }

    private function snapshot(): TwinSnapshot
    {
        return TwinStateNode::where('person_id', $this->subject->id)->where('competency_id', $this->competency->id)->firstOrFail()->currentSnapshot()->with('proficiencyLevel')->firstOrFail();
    }

    private function gap(): string
    {
        return app(RunGapAnalysisAction::class)->handle($this->subject, $this->profile)->items()->firstOrFail()->getRawOriginal('gap_category');
    }

    private function refuses(string $message, callable $do): void
    {
        try {
            $do();
        } catch (\DomainException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Không bị chặn: {$message}");
    }

    private function superAdmin(): User
    {
        $user = User::where('email', 'super-admin@system.local')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    public function test_formulas(): void
    {
        $run   = fn (ScoringRuleVersion $rule, array $rows) => app(RuleExecutor::class)->execute($rule->load('definitions'), array_map(fn ($r, $i) => ['id' => "r{$i}", 'score' => (float) $r[1], 'source' => $r[0]], $rows, array_keys($rows)));
        $rows  = [['self', 5], ['manager', 2], ['manager', 4], ['expert', 3]];
        $rule  = $this->rule('weighted_average', ['self' => 1, 'manager' => 4, 'expert' => 5]);
        $this->assertEqualsWithDelta(3.5, $run($this->rule('simple_average'), $rows)['score'], 1e-9);
        $result = $run($rule, $rows); // (5×1 + 3×4 + 3×5) / 10
        $this->assertEqualsWithDelta(3.2, $result['score'], 1e-9);
        $this->assertEqualsWithDelta(1, array_sum($result['weights']), 1e-9);
        $this->assertEqualsWithDelta(0.2, $result['weights']['r1'], 1e-9); // hai quản lý chia đôi phần 0,4
        $this->assertEqualsWithDelta(3 + 1 / 3, $run($rule, [['self', 5], ['expert', 3]])['score'], 1e-9); // nguồn chưa chấm thì không tính
        $this->assertNull($run($this->rule('weighted_average', ['self' => 0]), [['self', 5]])['score']);
        $this->refuses('chưa khai trọng số', fn () => $run($this->rule('weighted_average', ['self' => 1]), $rows));

        $this->assertSame(array_map(fn ($m) => RuleTemplateCode::WEIGHT_PREFIX . $m->value, AssessmentMethod::cases()), RuleTemplateCode::WeightedAverage->requiredVariableCodes());
    }

    public function test_chain_uses_the_rule_of_its_framework(): void
    {
        $rule = $this->rule('weighted_average', ['self' => 0.2, 'manager' => 0.3, 'expert' => 0.5]);
        $this->useRule($rule);
        $this->rule('simple_average'); // quy tắc khác cũng đang hiệu lực, không được dùng

        $this->complete($this->form('self'), 5, [$this->mapping('verified')->id]);
        $this->complete($this->form('manager', $this->assessors[0]), 3);
        $this->complete($this->form('expert', $this->assessors[1]), 3);

        $snapshot = $this->snapshot();
        $this->assertSame(['3.40', 'L3', 3, 3, $rule->id], [$snapshot->numeric_score, $snapshot->proficiencyLevel->level_code, $snapshot->version_number, $snapshot->confidence_level, $snapshot->scoring_rule_version_id]);
        $this->assertEqualsCanonicalizing(['0.2000', '0.3000', '0.5000'], $snapshot->inputs()->get()->pluck('contribution_weight')->all());
        $this->assertTrue(app(VerifySnapshotHashAction::class)->handle($snapshot));

        $matrix = app(GetSubjectCycleScoreMatrixHandler::class)->handle(new GetSubjectCycleScoreMatrixQuery($this->cycle, $this->subject));
        $this->assertSame([3.4, -0.6, 3], [$matrix['rows'][0]['final_score'], $matrix['rows'][0]['gap'], $matrix['rows'][0]['confidence']]);
        $rule->update(['status' => 'retired']); // xem lại đợt cũ vẫn ra đúng điểm
        $this->assertSame(3.4, app(GetSubjectCycleScoreMatrixHandler::class)->handle(new GetSubjectCycleScoreMatrixQuery($this->cycle, $this->subject))['rows'][0]['final_score']);

        $item = app(RunGapAnalysisAction::class)->handle($this->subject, $this->profile)->items()->with('missingRequirements')->firstOrFail();
        $this->assertSame('needs_reinforcement', $item->getRawOriginal('gap_category'));
        $this->assertSame(1, (int) $item->numeric_gap);
        $this->assertNotEmpty($item->missingRequirements);
        $this->assertTrue($item->missingRequirements->every(fn ($r) => str_contains($r->description, 'L4')));
    }

    public function test_rounding_error_does_not_drop_a_level(): void
    {
        $this->useRule($this->rule('weighted_average', ['self' => 0.1, 'manager' => 0.7, 'expert' => 0.2]));
        $this->complete($this->form('self'), 3);
        $this->complete($this->form('manager', $this->assessors[0]), 3);
        $this->complete($this->form('expert', $this->assessors[1]), 3);
        $this->assertSame(['3.00', 'L3'], [$this->snapshot()->numeric_score, $this->snapshot()->proficiencyLevel->level_code]);
    }

    public function test_assignment_needs_an_approved_framework_with_a_live_rule(): void
    {
        $set = $this->useRule(...);
        $set(null);
        $this->refuses('chưa gắn quy tắc', fn () => $this->form('self'));
        $set($this->rule('simple_average', status: 'draft'));
        $this->refuses('chưa có hiệu lực', fn () => $this->form('self'));
        $set($expired = $this->rule('simple_average'));
        $expired->update(['effective_to' => now()->subDays(2)]);
        $this->refuses('hết hiệu lực', fn () => $this->form('self'));
        $expired->update(['effective_to' => today()]); // còn hiệu lực hết ngày cuối
        $this->form('self');

        $other = $this->competency->domain->competencies()->create(['code' => 'T-C2', 'name' => 'T']);
        [$wrong] = $this->framework('T-F2', $other, $this->rule('simple_average'));
        $this->refuses('thiếu 1 năng lực bắt buộc', fn () => $this->form('manager', $this->assessors[0], $wrong));
        [$draft] = $this->framework('T-F3', $this->competency, $this->rule('simple_average'), 'draft');
        $this->refuses('Bản nháp', fn () => $this->form('manager', $this->assessors[0], $draft));
    }

    public function test_only_own_verified_evidence_for_the_same_competency_counts(): void
    {
        $form = $this->form('self');
        foreach ([null, 'rejected', 'revoked', 'expired'] as $status) {
            $this->refuses('chưa được xác minh', fn () => $this->answer($form, 3, [$this->mapping($status)->id]));
        }
        $this->refuses('chính người được đánh giá', fn () => $this->answer($form, 3, [$this->mapping('verified', $this->assessors[0])->id]));

        $other = $this->competency->domain->competencies()->create(['code' => 'T-C2', 'name' => 'T']);
        [, $foreign] = $this->framework('T-F2', $other, null);
        $this->refuses('không thuộc khung', fn () => $this->answer($form, 3, [], $foreign));
        $mapping = $this->mapping('verified');
        $mapping->update(['criterion_id' => $foreign[3]->id]);
        $this->refuses('đúng năng lực', fn () => $this->answer($form, 3, [$mapping->id]));
        $this->answer($form, 3, [$this->mapping('partially_verified')->id]);
        $this->assertSame(1, $form->criterionResults()->count());
    }

    public function test_revoked_evidence_stays_flagged_until_its_form_is_voided(): void
    {
        $mapping = $this->mapping('verified');
        $tainted = $this->complete($this->form('self'), 5, [$mapping->id]);
        $this->assertSame('met', $this->gap());

        $this->verify($mapping->evidence, 'revoked');
        $this->assertTrue($this->snapshot()->has_invalidated_inputs);
        $clean = $this->complete($this->form('manager', $this->assessors[0]), 3);
        $this->assertTrue($this->snapshot()->has_invalidated_inputs); // điểm mới vẫn gồm phiếu cũ
        $this->assertSame('expired', $this->gap());

        app(VoidAppraisalFormAction::class)->handle($tainted);
        $snapshot = $this->snapshot();
        $this->assertSame([false, '3.00', 4], [$snapshot->has_invalidated_inputs, $snapshot->numeric_score, $snapshot->version_number]);
        $this->assertSame('needs_reinforcement', $this->gap());
        $this->assertSame(4, TwinSnapshot::where('state_node_id', $snapshot->state_node_id)->count()); // không ghi đè lịch sử

        app(VoidAppraisalFormAction::class)->handle($clean);
        $this->assertNull($this->snapshot()->numeric_score);
        $this->assertSame('insufficient_data', $this->gap());
    }

    public function test_cited_evidence_cannot_be_deleted_even_after_its_form_is_voided(): void
    {
        $free = $this->mapping('verified');
        app(DestroyEvidenceCriterionMappingAction::class)->handle($free);
        app(DestroyEvidenceAction::class)->handle($free->evidence);
        $this->assertSoftDeleted($free->evidence);

        $used    = $this->mapping('verified');
        $refused = function () use ($used) {
            $this->refuses('đã được viện dẫn', fn () => app(DestroyEvidenceAction::class)->handle($used->evidence));
            $this->refuses('đã được viện dẫn', fn () => app(DestroyEvidenceCriterionMappingAction::class)->handle($used));
        };
        $form = $this->form('self');
        $this->answer($form, 3, [$used->id]);
        $refused();
        app(SubmitAppraisalFormAction::class)->handle($form->fresh());
        app(CompleteAppraisalFormAction::class)->handle($form->fresh());
        $refused();
        app(VoidAppraisalFormAction::class)->handle($form->fresh());
        $refused();
        $this->assertNotSoftDeleted($used->evidence);
        $this->assertModelExists($used);
    }

    public function test_scored_assignment_and_cycle_need_the_form_voided_first(): void
    {
        $form = $this->complete($this->form('self'), 3);
        $this->refuses('đã chốt', fn () => app(DestroyAppraisalAssignmentAction::class)->handle($form->assignment));
        $this->refuses('1 phiếu đã chốt', fn () => app(DestroyAppraisalCycleAction::class)->handle($this->cycle));
        $this->assertNotSoftDeleted($form->assignment);
        $this->assertNotSoftDeleted($this->cycle);

        app(VoidAppraisalFormAction::class)->handle($form);
        $this->assertNull($this->snapshot()->numeric_score);
        app(DestroyAppraisalAssignmentAction::class)->handle($form->assignment);
        app(DestroyAppraisalCycleAction::class)->handle($this->cycle);
        $this->assertSoftDeleted($form->assignment);
        $this->assertSoftDeleted($this->cycle);
    }

    public function test_invalid_evidence_only_flags_the_snapshot_that_relies_on_it(): void
    {
        $evidenceUsed = $this->mapping('verified');
        $mappingUsed  = $this->mapping('verified');
        $this->complete($this->form('self'), 2, [$evidenceUsed->id, $mappingUsed->id]);
        $this->cycle = AppraisalCycle::create(['organization_id' => $this->org->id, 'name' => 'T2', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 'active']);
        $this->complete($this->form('self'), 4, [$this->mapping('verified')->id]);

        // Điểm hiện hành lấy từ đợt mới, không dùng hai minh chứng của đợt cũ.
        $this->verify($evidenceUsed->evidence, 'revoked');
        app(UpdateEvidenceCriterionMappingStatusAction::class)->handle($mappingUsed, EvidenceCriterionMappingStatus::Rejected);
        $this->assertSame([false, 2, '4.00'], [$this->snapshot()->has_invalidated_inputs, $this->snapshot()->version_number, $this->snapshot()->numeric_score]);
    }

    public function test_evidence_withdrawn_before_completion_flags_the_new_snapshot(): void
    {
        $mapping = $this->mapping('verified');
        $form    = $this->form('self');
        $this->answer($form, 3, [$mapping->id]);
        app(SubmitAppraisalFormAction::class)->handle($form->fresh());
        app(WithdrawEvidenceAction::class)->handle($mapping->evidence->fresh(), User::firstOrFail(), 'Nộp nhầm');
        app(CompleteAppraisalFormAction::class)->handle($form->fresh());
        $this->assertTrue($this->snapshot()->has_invalidated_inputs);
        $this->assertSame('expired', $this->gap());
    }

    public function test_hash_covers_the_score_and_chains_to_the_previous_snapshot(): void
    {
        $this->complete($this->form('self'), 5);
        $this->complete($this->form('manager', $this->assessors[0]), 3);
        $check = fn (TwinSnapshot $snapshot) => app(VerifySnapshotHashAction::class)->handle($snapshot);
        $this->assertTrue($check($this->snapshot()));
        foreach (['numeric_score' => '5.00', 'proficiency_level_id' => null, 'confidence_level' => 5, 'has_invalidated_inputs' => true, 'version_number' => 9] as $column => $value) {
            $this->assertFalse($check($this->snapshot()->forceFill([$column => $value])), $column);
        }
        $changed = $this->snapshot()->load('predecessor');
        $changed->setRelation('predecessor', $changed->predecessor->forceFill(['snapshot_hash' => str_repeat('0', 64)]));
        $this->assertFalse($check($changed));
        // Bản chụp có từ trước dùng cách băm cũ, vẫn kiểm tra được.
        $old = TwinSnapshot::where('hash_version', 1)->get();
        $this->assertNotEmpty($old);
        $this->assertTrue($old->every($check));
    }

    public function test_database_refuses_to_change_or_delete_snapshots(): void
    {
        $this->complete($this->form('self'), 3);
        $snapshot = $this->snapshot();
        $row      = fn (string $table = 'twin_snapshots', string $key = 'id') => DB::table($table)->where($key, $snapshot->id);
        foreach ([
            fn () => $row()->update(['numeric_score' => 5]), fn () => $row()->update(['proficiency_level_id' => null]), fn () => $row()->update(['snapshot_hash' => 'x']),
            fn () => $row()->update(['hash_version' => 1]), fn () => $row()->update(['deleted_at' => now()]), fn () => $row()->update(['status' => 'draft']), fn () => $row()->delete(),
            fn () => $row('twin_snapshot_inputs', 'snapshot_id')->update(['contribution_weight' => 0]), fn () => $row('twin_snapshot_inputs', 'snapshot_id')->delete(),
            fn () => $row('twin_snapshot_contexts', 'snapshot_id')->delete(), fn () => DB::table('twin_state_nodes')->where('id', $snapshot->state_node_id)->delete(),
        ] as $i => $change) {
            try {
                $change();
                $this->fail("Thao tác {$i} không bị chặn.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('bat bien', $e->getMessage());
            }
        }
        $this->assertSame(1, $row()->update(['status' => 'superseded']));
        $this->expectExceptionMessage('bat bien');
        $row()->update(['status' => 'active']);
    }

    public function test_expired_evidence_flags_the_twin_overnight(): void
    {
        $due  = $this->mapping('verified');
        $part = $this->mapping('partially_verified');
        $live = $this->mapping('verified');
        $this->complete($this->form('self'), 3, [$due->id, $part->id, $live->id]);
        foreach ([[$due, today()->subDay()], [$part, today()->subDay()], [$live, today()]] as [$mapping, $date]) {
            $mapping->evidence->verification()->update(['expiry_date' => $date]);
        }
        $this->artisan('evidence:expire-verifications')->assertSuccessful();

        $this->assertSame(['expired', 'expired', 'verified'], array_map(fn ($m) => $m->evidence->verification()->first()->verification_status->value, [$due, $part, $live]));
        $this->assertSame([true, 2, '3.00'], [$this->snapshot()->has_invalidated_inputs, $this->snapshot()->version_number, $this->snapshot()->numeric_score]);
        $this->assertTrue(app(VerifySnapshotHashAction::class)->handle($this->snapshot()));
        $this->assertSame('expired', $this->gap());
        $this->assertDatabaseHas('activity_log', ['module' => 'evidence', 'action' => 'verification.expired', 'subject_id' => $due->evidence_id]);
        $this->artisan('evidence:expire-verifications')->assertSuccessful();
        $this->assertSame(2, $this->snapshot()->version_number);
    }

    public function test_assignment_stays_inside_the_organization(): void
    {
        $outside = Person::whereHas('user', fn ($q) => $q->where('email', 'assessor@demo.test'))->first()
            ?? app(MembershipSyncService::class)->ensurePerson(User::where('email', 'assessor@demo.test')->firstOrFail());
        $plain   = Person::create(['full_name' => 'Người ngoài']);
        $this->refuses('Người chấm không thuộc', fn () => $this->form('manager', $outside));
        $this->refuses('Người chấm không thuộc', fn () => $this->form('expert', $plain));
        $this->form('expert', $outside);

        Membership::where('person_id', $this->subject->id)->update(['effective_to' => now()->subHour()]);
        $this->refuses('Người được đánh giá không thuộc', fn () => $this->form('self'));
        Membership::where('person_id', $this->subject->id)->update(['effective_to' => null]);

        $own = $this->profile;
        $this->profile = RoleProfile::where('organization_id', '!=', $this->org->id)->where('status', 'active')->firstOrFail();
        $this->refuses('thuộc đơn vị khác', fn () => $this->form('self'));
        $this->profile = $own;
        DB::table('role_profiles')->where('id', $own->id)->update(['status' => 'draft']);
        $this->refuses('Bản nháp', fn () => $this->form('self'));
    }

    public function test_voiding_an_old_form_does_not_touch_a_newer_cycle(): void
    {
        $old         = $this->complete($this->form('self'), 2);
        $this->cycle = AppraisalCycle::create(['organization_id' => $this->org->id, 'name' => 'T2', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 'active']);
        $this->complete($this->form('self'), 4);
        app(VoidAppraisalFormAction::class)->handle($old);
        $this->assertSame(['4.00', 2], [$this->snapshot()->numeric_score, $this->snapshot()->version_number]);
    }

    public function test_frameworks_are_never_mixed_and_missing_data_is_not_zero(): void
    {
        $this->complete($this->form('self'), 5);
        [$next, $criteria] = $this->framework('T-F2', $this->competency, $this->rule('simple_average'));
        $this->complete($this->form('manager', $this->assessors[0], $next), 3, criteria: $criteria);
        $this->assertSame(['3.00', $next->id], [$this->snapshot()->numeric_score, $this->snapshot()->framework_version_id]);
        $this->complete($this->form('expert', $this->assessors[1], $next), null, criteria: $criteria);
        $this->assertSame('3.00', $this->snapshot()->numeric_score);
    }

    public function test_standards_are_imported_as_draft_and_never_overwrite(): void
    {
        $framework = CompetencyFramework::where('code', 'PT-KNL')->firstOrFail();
        $this->assertSame(['draft', null], [$framework->status->value, $framework->scoring_rule_version_id]);
        $links = $framework->frameworkCompetencies()->with('competencyVersion.proficiencyLevels.criteria')->orderBy('sort_order')->get();
        $this->assertCount(56, $links);
        $this->assertTrue($links->every(fn ($l) => $l->competencyVersion->status === 'draft'
            && $l->competencyVersion->proficiencyLevels->pluck('level_code')->all() === ['L1', 'L2', 'L3', 'L4', 'L5'] && $l->competencyVersion->proficiencyLevels->every(fn ($p) => $p->criteria->isEmpty())));
        $this->assertSame([7], array_values(array_unique(Competency::where('code', 'like', 'PT-%')->get()->countBy('domain_id')->all())));

        $first = $links[0]->competencyVersion;
        $first->update(['name' => 'Sai']);
        $this->artisan('import:competency-standards')->assertSuccessful();
        $this->assertSame(['Công dân số', 56], [$first->fresh()->name, $framework->frameworkCompetencies()->count()]);

        $first->update(['name' => 'Tên Sở duyệt']);
        $framework->update(['status' => 'active']);
        $this->artisan('import:competency-standards')->expectsOutputToContain('giữ nguyên')->assertSuccessful();
        $this->assertSame('Tên Sở duyệt', $first->fresh()->name);
        $this->assertSame(0, DB::table('proficiency_levels')->whereNull('deleted_at')->where('level_code', 'like', 'M%')->count());
    }

    public function test_screens_lock_used_rules_and_stay_out_of_the_menu(): void
    {
        $this->actingAs($this->superAdmin());
        $draft   = $this->rule('weighted_average', status: 'draft');
        $live    = $this->rule('weighted_average', ['self' => 1]);
        $payload = ['variable_code' => 'w_self', 'variable_name' => 'T', 'data_type' => 'decimal', 'value' => 0.25, 'is_required' => 1];
        $url     = fn (ScoringRuleVersion $rule, ?ScoringRuleVersion $family = null) => route('backend.scoring-rule-families.versions.definitions.store', [($family ?? $rule)->rule_family_id, $rule]);

        $this->post($url($draft), $payload)->assertSessionHasNoErrors();
        $this->assertSame('0.2500', $draft->definitions()->value('value'));
        $this->post($url($draft), ['variable_code' => 'w_expert', 'value' => -1] + $payload)->assertSessionHasErrors('value');
        $this->post($url($live), ['variable_code' => 'w_expert'] + $payload)->assertSessionHasErrors('variable_code');
        $this->post($url($draft, $live), $payload)->assertNotFound();
        $this->delete(route('backend.scoring-rule-families.versions.definitions.destroy', [$live->rule_family_id, $live, $live->definitions()->first()]))->assertSessionHasErrors();
        $this->delete(route('backend.scoring-rule-families.versions.destroy', [$live->rule_family_id, $live]))->assertSessionHasErrors();
        $this->get(route('backend.scoring-rule-families.edit', $draft->rule_family_id))->assertOk()->assertSee('0.25');

        $framework = CompetencyFramework::where('code', 'PT-KNL')->firstOrFail();
        $this->get(route('backend.competency-frameworks.edit', $framework))->assertOk()->assertDontSee('Quy tắc chấm điểm')->assertSee('chờ Sở duyệt');
        // Trang khung không còn cho chọn quy tắc; gửi lên cũng không đổi.
        $this->putJson(route('backend.competency-frameworks.update', $framework), ['name' => $framework->name, 'scoring_rule_version_id' => $draft->id])->assertRedirect();
        $this->assertNull($framework->fresh()->scoring_rule_version_id);
        $framework->update(['scoring_rule_version_id' => $draft->id]);
        $this->delete(route('backend.scoring-rule-families.versions.destroy', [$draft->rule_family_id, $draft]))->assertSessionHasErrors(); // đang gắn với khung

        $menu = json_encode(array_values(Navigation::groups(auth()->user())), JSON_UNESCAPED_UNICODE);
        foreach (['Bản sao số', 'Phân tích khoảng cách', 'Phiếu đánh giá', 'Quy tắc'] as $label) {
            $this->assertStringNotContainsString($label, $menu);
        }
        $this->assertStringContainsString('"Khung năng lực"', $menu); // danh mục, không có điểm cá nhân
        $this->get(route('backend.twin.nodes.index'))->assertOk();
        $this->get(route('backend.gap-analyses.index'))->assertOk();
    }
}

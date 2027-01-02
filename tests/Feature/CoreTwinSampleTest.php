<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Models\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\CompetencyFramework\Models\BaselineEvidenceRule;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Kết quả chấm của 17 tình huống ở docs/dac-ta-dot-a.md mục 6, và việc nạp, gỡ. */
class CoreTwinSampleTest extends TestCase
{
    use BuildsCoreTwin, DatabaseTransactions;

    public function test_scoring_situations_match_the_specification(): void
    {
        $met = ['LOI-01' => 'met', 'LOI-02' => 'met', 'LOI-03' => 'met', 'LOI-05' => 'met'];
        $this->assertSame($met, $this->gaps('P01'));

        // P02: 2,5 làm tròn xuống L2, chưa phải L3; đợt sau cả hai cùng cho L3.
        $history = $this->history('P02', 'LOI-01');
        $this->assertContains(['2.50', 2], $history);
        $this->assertSame(['3.00', 3], end($history));
        $this->assertSame($met, $this->gaps('P02'));

        $this->assertSame(['unmet'], array_values(array_unique($this->gaps('P03'))));

        $this->assertSame([['3.00', 3]], $this->history('P04', 'LOI-07')); // chỉ có chuyên gia
        $this->assertSame('needs_reinforcement', $this->gaps('P04')['LOI-07']);

        $this->assertSame([['0.00', 0], ['1.00', 1]], $this->history('P05', 'LOI-01'));
        $this->assertSame(['LOI-01' => 'unmet'] + $met, $this->gaps('P05'));

        $this->assertSame(['LOI-05' => 'expired'] + $met, array_merge(['LOI-05' => ''], $this->gaps('P06')));
        $this->assertSame($met, $this->gaps('P07')); // năng lực không bắt buộc không xuất hiện
        $this->assertSame([['1.00', 1]], $this->history('P07', 'LOI-06'));
        $this->assertSame('insufficient_data', $this->gaps('P08')['LOI-03']);
        $this->assertSame([['3.00', 3]], $this->history('P11', 'LOI-01')); // tự chấm 5, quản lý chấm 3
        $this->assertSame('expired', $this->gaps('P16')['LOI-02']);
    }

    public function test_below_first_level_is_a_result_and_not_missing_data(): void
    {
        $analysis = null;
        DB::transaction(function () use (&$analysis) {
            $node  = $this->node('P05', 'LOI-01');
            $first = $node->snapshots()->orderBy('version_number')->firstOrFail();
            $node->forceFill(['current_snapshot_id' => $first->id])->save();
            $analysis = app(RunGapAnalysisAction::class)->handle($this->person('P05'), RoleProfile::findOrFail(GapAnalysis::where('person_id', $this->person('P05')->id)->value('role_profile_id')));
        });
        $item = $analysis->items()->whereRelation('roleProfileCompetency.competency', 'code', 'MAU-LOI-01')->firstOrFail();
        $this->assertSame(['unmet', 3], [$item->getRawOriginal('gap_category'), (int) $item->numeric_gap]);
        $this->as('quan-ly-1')->get(route('backend.twin.nodes.show', $this->node('P05', 'LOI-01')))->assertOk()->assertSee('Chưa đạt cấp nào');
    }

    public function test_self_assessment_alone_gives_no_level_and_keeps_the_old_result(): void
    {
        $this->assertSame([], $this->history('P17', 'LOI-01'));
        $this->assertSame(['insufficient_data'], array_values(array_unique($this->gaps('P17'))));
        $cycle = AppraisalCycle::withoutGlobalScopes()->where('organization_id', $this->unit()->id)->where('name', 'Đợt mẫu lần 1')->firstOrFail();
        $this->as('quan-ly-1')->get(route('backend.appraisal-cycles.subjects.show', [$cycle, $this->person('P17')]))->assertOk()->assertSee('Chờ quản lý hoặc chuyên gia chấm');

        // P01 đã có kết quả từ đợt trước: đợt sau chỉ tự đánh giá thì kết quả cũ còn nguyên.
        $before = $this->history('P01', 'LOI-01');
        $form   = $this->assign('P01', 'T1', 'self')->form;
        $this->as('P01');
        foreach (['LOI-01', 'LOI-02', 'LOI-03', 'LOI-05'] as $code) {
            $this->post(route('backend.appraisal-forms.criterion-results.store', $form), ['criterion_id' => $this->criterion($code, 5), 'confidence_level' => 3, 'justification_reason' => 'T'])->assertSessionHasNoErrors();
        }
        $this->post(route('backend.appraisal-forms.submit', $form))->assertSessionHasNoErrors();
        $this->as('quan-ly-1')->post(route('backend.appraisal-forms.complete', $form));
        $this->assertSame('completed', $form->refresh()->status->value);
        $this->assertSame($before, $this->history('P01', 'LOI-01'));
    }

    public function test_removal_is_complete_and_refuses_to_touch_other_people(): void
    {
        $count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['persons', 'users', 'memberships', 'consents', 'evidences', 'twin_state_nodes', 'twin_snapshots', 'appraisal_forms', 'gap_analyses', 'organizations', 'competencies', 'labor_profiles']);
        $kept  = CompetencyFramework::where('code', 'like', 'MAU-%')->where('code', '!=', SeedCoreTwin::FRAMEWORK)->count();

        $guest = Person::create(['full_name' => 'Người thêm sau'])->markSynthetic();
        $added = app(\Modules\Organization\Services\MembershipSyncService::class)->joinWithoutAccount($guest, $this->unit(), 'T');
        $full  = $count();
        $this->artisan('sample:core-twin --remove')->assertFailed();
        $this->assertSame($full, $count());

        DB::table('membership_hr_details')->where('membership_id', $added->id)->delete();
        $added->forceDelete();
        $guest->forceDelete();
        $this->artisan('sample:core-twin --remove')->assertSuccessful();
        $empty = $count();
        $this->artisan('sample:core-twin')->assertSuccessful();
        $this->artisan('sample:core-twin --remove')->assertSuccessful();
        $this->assertSame($empty, $count());
        $this->assertSame($kept, CompetencyFramework::where('code', 'like', 'MAU-%')->count());
    }

    public function test_core_framework_stays_a_draft_and_keeps_its_rule(): void
    {
        $this->artisan('import:core-framework')->assertSuccessful();
        $this->artisan('import:core-framework')->assertSuccessful(); // chạy lại không nhân đôi
        $framework = CompetencyFramework::where('code', 'KNL-LOI')->sole();
        $this->assertSame(['draft', 8], [$framework->status->value, $framework->frameworkCompetencies()->count()]);
        $this->assertSame(['w_expert' => '1.0000', 'w_manager' => '1.0000', 'w_self' => '0.0000'], $framework->scoringRuleVersion->definitions()->orderBy('variable_code')->pluck('value', 'variable_code')->all());
        $criteria = $framework->competencyVersions()->with('proficiencyLevels.criteria')->get()->flatMap->proficiencyLevels->flatMap->criteria->pluck('id');
        $rules    = BaselineEvidenceRule::whereIn('criterion_id', $criteria)->get();
        $this->assertCount(89, $rules);
        $this->assertEqualsCanonicalizing(['common', 'private_sector', 'public_sector'], $rules->pluck('sector_type.value')->unique()->values()->all());
        $this->assertSame(3, RoleProfile::whereRelation('jobPosition', 'code', 'like', 'LOI-VT-%')->where('status', 'draft')->count());

        $form = $this->assign('P01', 'T1')->form;
        $this->as('quan-ly-1')->get(route('backend.appraisal-forms.show', $form))->assertOk()->assertSee('Chưa đạt cấp nào')->assertSee('Gợi ý minh chứng');
    }
}

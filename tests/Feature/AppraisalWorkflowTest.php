<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Support\CycleProgress;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Cả luồng một đợt qua giao diện: giao việc, chấm, nộp, chốt, vào Bản sao số; hủy rồi giao lại; và các chỗ phải chặn. */
class AppraisalWorkflowTest extends TestCase
{
    use BuildsCoreTwin;

    private function newCycle(): AppraisalCycle
    {
        $this->as('quan-ly-1')->post(route('backend.appraisal-cycles.store'), ['name' => 'Đợt mẫu T8', 'start_date' => today()->toDateString(), 'end_date' => today()->addMonth()->toDateString()])->assertSessionHasNoErrors();

        return AppraisalCycle::where('name', 'Đợt mẫu T8')->sole();
    }

    /** @param  list<string>  $people */
    private function give(AppraisalCycle $cycle, array $people, array $sources = [])
    {
        return $this->as('quan-ly-1')->from(route('backend.appraisal-cycles.edit', $cycle))->post(route('backend.appraisal-cycles.assignments.store', $cycle), $sources + [
            'subject_person_ids' => array_map(fn (string $key) => $this->person($key)->id, $people), 'manager_person_id' => $this->user('quan-ly-1')->person->id, 'due_date' => today()->addWeek()->toDateString(),
        ]);
    }

    private function progress(AppraisalCycle $cycle): CycleProgress
    {
        return CycleProgress::of([$cycle->fresh()])[$cycle->id];
    }

    public function test_one_form_goes_from_assignment_to_the_twin(): void
    {
        $cycle = $this->newCycle();
        $this->assertStringContainsString('Chọn người được chấm', $this->progress($cycle)->next());
        $this->get(route('backend.appraisal-cycles.index'))->assertOk()->assertSee('appraisal-cycle-table');
        $this->getJson(route('backend.api.appraisal-cycles', ['q' => 'Đợt mẫu T8']))->assertOk()->assertJsonPath('data.0.action', 'Giao việc')->assertJsonPath('last_row', 1);

        $this->give($cycle, ['P01', 'P02'], ['self' => 1])->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã giao 4 phiếu chấm.');
        $this->give($cycle, ['P01', 'P03'])->assertSessionHas('success', 'Đã giao 1 phiếu chấm. Bỏ qua 1 phiếu đã giao trước đó.');
        $this->assertSame([3, 5, 5], [$this->progress($cycle)->people, $this->progress($cycle)->total, $this->progress($cycle)->open]);

        $form = AppraisalAssignment::where('cycle_id', $cycle->id)->where('subject_person_id', $this->person('P01')->id)->where('assessment_method', 'manager')->sole()->form;
        $page = $this->get(route('backend.appraisal-forms.show', $form))->assertOk()->assertSee('Vị trí cần mức này')->assertDontSee('Nộp phiếu</button>', false);
        $list = $page->viewData('checklist');
        $this->assertSame(0, $page->viewData('standing')->scored);

        foreach ($list as $index => $group) {
            $need  = $group['role_profile_competency'];
            $goal  = $group['criteria']->first(fn ($i) => $i['level']->level_value == $need->target_level)['criterion']->id;
            $first = $group['criteria']->first()['criterion']->id;
            $input = $index === 0 ? ['criterion_id' => "insufficient:{$first}"] : ['criterion_id' => $goal, 'confidence_level' => 2, 'justification_reason' => 'Quan sát trực tiếp.'];
            $next  = $list->get($index + 1);
            $this->post(route('backend.appraisal-forms.criterion-results.store', $form), $input + ['competency' => $need->competency_id])->assertSessionHasNoErrors()
                ->assertRedirect(route('backend.appraisal-forms.show', $form) . ($next ? '#nang-luc-' . $next['role_profile_competency']->competency_id : ''));
        }
        $unclear = $form->criterionResults()->where('competency_id', $list[0]['role_profile_competency']->competency_id)->sole();
        $this->assertTrue($unclear->is_insufficient_data);
        $this->assertNull($unclear->numeric_score);

        $this->get(route('backend.appraisal-forms.show', $form))->assertSee('Nộp phiếu</button>', false);
        $this->post(route('backend.appraisal-forms.submit', $form))->assertSessionHasNoErrors();
        $this->assertStringContainsString('chốt 1 phiếu', $this->progress($cycle)->next());
        $subject = route('backend.appraisal-cycles.subjects.show', [$cycle, $this->person('P01')]);
        $this->get($subject)->assertOk()->assertSee('Xem và chốt 1 phiếu đã nộp.')->assertSee(route('backend.appraisal-forms.show', $form))->assertSee('Người tiếp theo')
            ->assertSee('Quan sát trực tiếp.')->assertSee('Chờ chốt phiếu')->assertSee('Chốt phiếu</button>', false); // đủ căn cứ để chốt ngay tại đây
        $this->post(route('backend.appraisal-forms.complete', $form))->assertSessionHasNoErrors()->assertRedirect($subject);
        $this->get($subject)->assertOk()->assertSee('nộp phiếu.')->assertDontSee('Chờ chốt phiếu')->assertSee('Đã đáp ứng'); // còn phiếu tự đánh giá

        $page = $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk()->assertSee('Năng lực người chấm chưa đủ căn cứ');
        $this->assertArrayHasKey($this->person('P01')->id, $page->viewData('results'));
        $code = substr($list[1]['role_profile_competency']->competency->code, 4);
        $this->assertSame($list[1]['role_profile_competency']->target_level, $this->node('P01', $code)->currentSnapshot->levelValue());
        $this->get(route('backend.appraisal-forms.show', $form))->assertSee('Đã chốt, đã tính vào Bản sao số')->assertSee('Quan sát trực tiếp.');
    }

    public function test_a_removed_or_voided_form_can_be_given_again(): void
    {
        $cycle = $this->newCycle();
        $this->give($cycle, ['P01'])->assertSessionHasNoErrors();
        $first = $cycle->assignments()->sole();
        $this->delete(route('backend.appraisal-cycles.assignments.destroy', [$cycle, $first]))->assertSessionHasNoErrors();
        $this->assertSame(AppraisalCycleStatus::Planning, $cycle->fresh()->status);

        $this->give($cycle, ['P01'])->assertSessionHasNoErrors()->assertRedirect();
        $second = $cycle->assignments()->sole();
        $this->post(route('backend.appraisal-forms.void', $second->form))->assertSessionHasNoErrors();
        $this->assertStringContainsString('Mọi phiếu đã hủy', $this->progress($cycle)->next());

        $this->give($cycle, ['P01'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã giao 1 phiếu chấm.');
        $this->assertSame([1, 3], [$cycle->assignments()->count(), AppraisalAssignment::withTrashed()->where('cycle_id', $cycle->id)->count()]);
        $this->assertSame(1, $this->progress($cycle)->total);
    }

    public function test_only_people_and_assessors_who_can_do_the_work_are_accepted(): void
    {
        $cycle = $this->newCycle();
        $page  = $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk();
        $this->assertSame('Chưa đồng ý cho dùng thông tin năng lực', $page->viewData('candidates')[$this->person('P13')->id]->blocked);
        $this->assertNull($page->viewData('candidates')[$this->person('P01')->id]->blocked);
        $this->assertEqualsCanonicalizing([$this->user('quan-ly-1')->person->id, $this->user('chuyen-gia')->person->id], $page->viewData('assessors')->keys()->all());

        $refused = function (string $message, array $people, array $sources = []) use ($cycle) {
            $this->give($cycle, $people, $sources)->assertSessionHasErrors('error');
            $this->assertStringContainsString($message, session('errors')->first('error'));
            $this->assertSame(0, $cycle->assignments()->count()); // vướng một người thì không giao ai
        };
        $refused('Chưa đồng ý', ['P01', 'P13']);
        $refused('ít nhất một người chấm', ['P01'], ['manager_person_id' => null]);
        $refused('hai người khác nhau', ['P01'], ['expert_person_id' => $this->user('quan-ly-1')->person->id]);
        $refused('chưa có quyền chấm', ['P01'], ['manager_person_id' => $this->person('P02')->id]);
        $refused('Hạn chót phải nằm trong', ['P01'], ['due_date' => today()->addYear()->toDateString()]);

        $noAccount = $page->viewData('candidates')->first(fn ($p) => $p->blocked === null && ! $p->hasAccount);
        $this->assertNotNull($noAccount);
        $this->post(route('backend.appraisal-cycles.assignments.store', $cycle), ['subject_person_ids' => [$noAccount->id], 'self' => 1, 'due_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('error');
        $this->assertStringContainsString('chưa có tài khoản', session('errors')->first('error'));
    }

    public function test_a_form_is_overdue_only_after_its_last_day(): void
    {
        $cycle = $this->newCycle();
        $this->give($cycle, ['P01'], ['due_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->travelTo(today()->setTime(15, 0));
        $this->assertSame(0, $this->progress($cycle)->overdue);
        $this->travelTo(today()->addDay()->setTime(8, 0));
        $this->assertSame(1, $this->progress($cycle)->overdue);
        $this->assertSame('error', $this->progress($cycle)->tone());
        $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertSee('Quá hạn');
    }

    public function test_name_and_dates_can_be_changed_but_not_past_given_deadlines(): void
    {
        $cycle = $this->newCycle();
        $this->give($cycle, ['P01'])->assertSessionHasNoErrors();
        $save = fn (array $input) => $this->put(route('backend.appraisal-cycles.update', $cycle), $input + ['name' => 'Tên mới', 'start_date' => today()->toDateString(), 'end_date' => today()->addMonths(2)->toDateString()]);
        $save(['end_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('error');
        $save(['end_date' => today()->subDay()->toDateString()])->assertSessionHasErrors('end_date');
        $save([])->assertSessionHasNoErrors();
        $this->assertSame(['Tên mới', today()->addMonths(2)->toDateString()], [$cycle->fresh()->name, $cycle->fresh()->end_date->toDateString()]);
        $this->assertDatabaseHas('activity_log', ['module' => 'appraisal', 'action' => 'cycle.updated', 'subject_id' => $cycle->id]);
    }

    public function test_conclusions_match_the_twin_everywhere(): void
    {
        $this->as('quan-ly-1');
        $cycle = AppraisalCycle::where('organization_id', $this->unit()->id)->where('name', 'Đợt mẫu lần 1')->sole();
        $twin  = $this->get(route('backend.appraisal-cycles.edit', $cycle))->viewData('results');
        $same  = 0;
        foreach (['P01', 'P02', 'P03', 'P04'] as $key) {
            $id    = $this->person($key)->id;
            $items = $twin[$id]->items->keyBy('competencyId');
            foreach ($this->get(route('backend.appraisal-cycles.subjects.show', [$cycle, $id]))->assertOk()->viewData('rows') as $row) {
                $node = $items[$row['competency']->id];
                // Người đã chấm lại ở đợt sau thì Bản sao số theo đợt sau.
                if ($node->level === $row['level'] && $row['need']?->is_mandatory) {
                    $this->assertSame($node->category, $row['category'], "{$key} {$node->name}");
                    $same++;
                }
            }
        }
        $this->assertGreaterThan(5, $same);
    }

    public function test_only_people_scored_in_the_cycle_count_as_its_result(): void
    {
        $cycle = $this->newCycle();
        $this->give($cycle, ['P01'])->assertSessionHasNoErrors(); // P01 đã có kết quả từ đợt T0
        $page = $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk()->assertSee('Kết quả từ đợt trước')->assertSee('Chưa nộp');
        $this->assertCount(0, $page->viewData('scored'));
        $this->assertSame(['open' => 1], $page->viewData('counts')->all()); // còn việc thì xếp theo việc, không theo kết quả cũ

        DB::table('appraisal_forms')->where('id', $cycle->assignments()->sole()->form->id)->update(['status' => 'submitted']);
        $this->give($cycle, ['P02'])->assertSessionHasNoErrors();
        $names = fn (array $query) => $this->get(route('backend.appraisal-cycles.edit', [$cycle, ...$query]))->assertOk()->viewData('people')->pluck('name')->all();
        [$p01, $p02] = [$this->person('P01')->full_name, $this->person('P02')->full_name];
        $this->assertSame([$p01, $p02], $names([])); // chờ chốt đứng trước
        $this->assertSame([$p02], $names(['group' => 'open']));
        $this->assertSame([$p02], $names(['q' => mb_strtoupper($p02)]));
        $this->assertSame([], $names(['q' => $p02, 'group' => 'waiting']));
    }

    public function test_list_cost_does_not_grow_with_the_number_of_cycles(): void
    {
        $this->as('quan-ly-1');
        $url   = fn (array $query = []) => $this->getJson(route('backend.api.appraisal-cycles', $query))->assertOk();
        $count = function () use ($url) {
            $url(); // lần đầu nạp quyền
            DB::flushQueryLog();
            DB::enableQueryLog();
            $url();

            return count(DB::getQueryLog());
        };
        $before = $count();
        $old    = AppraisalCycle::where('organization_id', $this->unit()->id)->first();
        for ($i = 1; $i <= 60; $i++) {
            $made = AppraisalCycle::create(['organization_id' => $this->unit()->id, 'name' => "Đợt cũ {$i}", 'start_date' => '2025-01-01', 'end_date' => '2025-02-01', 'status' => $i <= 30 ? 'completed' : 'planning']);
            $task = $old->assignments()->first()->replicate(['is_current'])->fill(['cycle_id' => $made->id]);
            $i <= 30 && $task->save();
        }
        $this->assertLessThanOrEqual($before + 2, $count());

        $page = $url(['year' => '2025']);
        $this->assertSame([60, 20, 3], [$page->json('last_row'), count($page->json('data')), $page->json('last_page')]);
        $this->assertSame('planning', $page->json('data.0.status')); // còn việc đứng trước
        $this->assertEquals(['planning' => 30, 'completed' => 30], $page->json('counts'));
        $this->assertSame('Đợt cũ 1', $url(['year' => '2025', 'sort' => [['field' => 'name', 'dir' => 'asc']]])->json('data.0.name'));
        $this->assertSame(30, $url(['year' => '2025', 'status' => 'completed'])->json('last_row'));
        $this->assertSame(11, $url(['q' => 'Đợt cũ 1'])->json('last_row'));
        $this->assertSame(0, $url(['q' => '%'])->json('last_row'));
    }

    public function test_statuses_were_recomputed_for_old_cycles(): void
    {
        foreach (AppraisalCycle::with('assignments.form')->get() as $cycle) {
            $before = $cycle->status;
            $cycle->refreshStatus();
            $this->assertSame($cycle->fresh()->status, $before, $cycle->name);
        }
    }
}

<?php

namespace Tests\Feature;

use App\Console\Commands\SeedCoreTwin;
use App\Enums\RoleEnum;
use App\Models\Membership;
use App\Models\Person;
use App\Models\User;
use App\Services\AssessmentNotifier;
use App\Support\Navigation;
use App\Support\UnitPeople;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Models\ActivityLog;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Support\CycleCandidates;
use Modules\Evidence\Models\Evidence;
use Modules\RoleProfile\Models\JobPosition;
use Tests\BuildsCoreTwin;
use Tests\TestCase;

/** Trang Nhân sự và vị trí, thông báo của quy trình đánh giá, tên gọi theo nơi triển khai, menu gọn. */
class PeopleAndNoticesTest extends TestCase
{
    use BuildsCoreTwin {
        setUp as private loadPeople;
    }
    use DatabaseTransactions;

    protected function setUp(): void
    {
        $this->loadPeople();
        config(['navigation.show_phase_two' => true]);
    }

    private function newCycle(): AppraisalCycle
    {
        return AppraisalCycle::create(['organization_id' => $this->unit()->id, 'name' => 'Đợt thử thông báo', 'start_date' => today(), 'end_date' => today()->addMonth(), 'status' => 'active']);
    }

    private function membership(Person $person): Membership
    {
        return Membership::where('person_id', $person->id)->where('organization_id', $this->unit()->id)->activeNow()->sole();
    }

    private function otherPosition(Person $person): JobPosition
    {
        return JobPosition::withoutGlobalScopes()->where('organization_id', $this->unit()->id)->where('status', 'active')->whereKeyNot($this->membership($person)->position_id)->assignable()->firstOrFail();
    }

    private function notices(string $key, string $type): \Illuminate\Support\Collection
    {
        return $this->user($key)->notifications()->where('data->type', $type)->get();
    }

    // ── Nhân sự và vị trí ─────────────────────────────────────────────

    public function test_filters_match_the_counts_and_the_people_in_each_state(): void
    {
        $unit = $this->unit();
        $gone = $this->person('P05');
        $this->membership($gone)->update(['position_id' => null]);
        $this->as('quan-ly-1');

        foreach ([UnitPeople::NO_POSITION, UnitPeople::NO_CONSENT, UnitPeople::NO_EVIDENCE] as $state) {
            $people = UnitPeople::query($unit->id, $state)->get();
            $this->assertNotEmpty($people, $state);
            $page = $this->get(route('backend.people.index', ['state' => $state]))->assertOk();
            $this->assertSame($people->count(), $page->viewData('counts')[$state], $state);
            $this->assertEqualsCanonicalizing($people->modelKeys(), $page->viewData('people')->pluck('id')->all(), $state);
        }
        $this->assertContains($gone->id, UnitPeople::query($unit->id, UnitPeople::NO_POSITION)->pluck('id'));
        foreach (UnitPeople::query($unit->id, UnitPeople::NO_EVIDENCE)->get() as $person) {
            $this->assertFalse(Evidence::whereIn('person_id', $person->groupIds())->where('organization_id', $unit->id)->exists(), $person->full_name);
        }
        $this->get(route('backend.people.index', ['state' => 'bia']))->assertSessionHasErrors('state');
    }

    public function test_manager_assigns_one_position_to_many_people_without_touching_history(): void
    {
        $withAccount = $this->person('P01');
        $without     = $this->person('P05');
        $this->assertNull($without->user_id);
        $position = $this->otherPosition($withAccount);
        $this->membership($without)->update(['position_id' => null]);
        $old    = $this->membership($withAccount)->position_id;
        $tables = ['twin_snapshots', 'twin_state_nodes', 'appraisal_assignments', 'appraisal_forms', 'appraisal_criterion_results', 'gap_summaries', 'training_orders', 'training_order_participants', 'labor_profiles', 'evidences'];
        $state  = fn () => array_map(fn ($table) => md5(DB::table($table)->orderBy('id')->get()->toJson()), array_combine($tables, $tables));
        $before = $state();
        $joined = $this->membership($withAccount)->only(['role_id', 'effective_from', 'effective_to', 'status']);
        $roles  = DB::table('model_has_roles')->where('model_id', $withAccount->user_id)->orderBy('role_id')->get()->toJson();

        $this->as('quan-ly-1')->post(route('backend.people.assign'), ['ids' => [$withAccount->id, $without->id], 'position_id' => $position->id])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame([$position->id, $position->id], [$this->membership($withAccount)->position_id, $this->membership($without)->position_id]);
        $this->assertSame($before, $state());
        $this->assertEquals($joined, $this->membership($withAccount)->only(array_keys($joined)));
        $this->assertSame($roles, DB::table('model_has_roles')->where('model_id', $withAccount->user_id)->orderBy('role_id')->get()->toJson());

        $log = ActivityLog::withoutGlobalScopes()->where('action', 'member.position_changed')->where('subject_id', $this->membership($withAccount)->id)->sole();
        $kept = DB::table('activity_log_contexts')->where('log_id', $log->id)->get()->toJson();
        $this->assertStringContainsString($old, $kept);
        $this->assertStringContainsString($position->id, $kept);

        // Gán lại đúng vị trí cũ: không đổi, không thêm nhật ký.
        $this->post(route('backend.people.assign'), ['ids' => [$withAccount->id], 'position_id' => $position->id])->assertSessionHasNoErrors();
        $this->assertSame(1, ActivityLog::withoutGlobalScopes()->where('action', 'member.position_changed')->where('subject_id', $this->membership($withAccount)->id)->count());
    }

    public function test_assigning_refuses_people_and_positions_of_another_unit(): void
    {
        $mine    = $this->person('P01');
        $other   = $this->unit(SeedCoreTwin::AGENCY);
        $foreign = Person::activeIn($other->id)->whereNotIn('persons.id', Person::activeIn($this->unit()->id)->select('persons.id'))->firstOrFail();
        $theirs  = JobPosition::withoutGlobalScopes()->where('organization_id', $other->id)->firstOrFail();
        $held    = $this->membership($mine)->position_id;
        $send    = fn (array $ids, string $position) => $this->post(route('backend.people.assign'), ['ids' => $ids, 'position_id' => $position, 'organization_id' => $other->id]);

        $this->as('quan-ly-1');
        $send([$mine->id, $foreign->id], $this->otherPosition($mine)->id)->assertSessionHasErrors();
        $send([$mine->id], $theirs->id)->assertSessionHasErrors();
        $send([], $held)->assertSessionHasErrors();
        $this->assertSame($held, $this->membership($mine)->position_id);

        $this->as('P01')->post(route('backend.people.assign'), ['ids' => [$mine->id], 'position_id' => $held])->assertForbidden();
    }

    public function test_cycle_page_sends_each_blocked_reason_to_its_filtered_list(): void
    {
        $this->membership($this->person('P05'))->update(['position_id' => null]);
        $cycle = $this->newCycle();
        $page  = $this->as('quan-ly-1')->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk();
        $stuck = CycleCandidates::subjects($cycle)->whereNotNull('stuckAt')->groupBy('stuckAt');
        $this->assertTrue($stuck->has(UnitPeople::NO_POSITION));
        foreach ($stuck as $state => $people) {
            $page->assertSee(route('backend.people.index', ['state' => $state]), false);
            $listed = UnitPeople::query($this->unit()->id, $state)->pluck('persons.id');
            $this->assertEmpty($people->pluck('id')->diff($listed), $state);
        }
    }

    // ── Thông báo ─────────────────────────────────────────────────────

    public function test_notices_reach_the_right_people_without_personal_details(): void
    {
        $assignment = AppraisalAssignment::whereIn('subject_person_id', $this->person('P02')->groupIds())->where('assessor_person_id', $this->user('quan-ly-1')->person->id)->whereHas('form')->firstOrFail();
        $cycle      = $assignment->cycle;
        $subject    = $this->person('P02');
        $expert     = $this->user('chuyen-gia');
        $notifier   = app(AssessmentNotifier::class);

        $notifier->formsAssigned($cycle->assignments()->whereKey($assignment->id)->get(), $expert);
        $notice = $this->notices('quan-ly-1', 'appraisal_assigned')->sole();
        $this->assertSame(route('backend.appraisal-forms.show', $assignment->form), $notice->data['url']);

        $notifier->formSubmitted($assignment->form, $expert);
        $notifier->formSubmitted($assignment->form, $expert); // chưa đọc thì không gửi thêm
        $close = $this->notices('quan-ly-1', 'appraisal_to_close')->sole();

        $evidence = Evidence::where('person_id', $this->person('P01')->id)->firstOrFail();
        $notifier->clarificationAsked($evidence, $expert);
        $asked = $this->notices('P01', 'evidence_question')->sole();
        $this->assertCount(0, $this->notices('P02', 'evidence_question'));

        foreach ([$notice, $close, $asked] as $row) {
            $text = json_encode($row->data, JSON_UNESCAPED_UNICODE);
            $this->assertStringNotContainsString($subject->full_name, $text);
            $this->assertStringNotContainsString($this->person('P01')->full_name, $text);
            $this->assertStringNotContainsString($evidence->title, $row->data['title'] . $row->data['body']);
        }
        foreach (['appraisal_assigned', 'evidence_question', 'appraisal_to_close'] as $type) {
            $this->assertArrayHasKey($type, config('notification_types')['Đánh giá năng lực']);
        }
    }

    public function test_assigning_on_screen_sends_one_notice_per_assessor_and_none_to_the_actor(): void
    {
        $cycle  = $this->newCycle();
        $people = CycleCandidates::subjects($cycle)->whereNull('stuckAt')->where('hasAccount', true)->reject(fn ($p) => $p->id === $this->user('quan-ly-1')->person->id)->take(2);
        $this->assertCount(2, $people);
        DB::table('notifications')->delete();

        $this->as('quan-ly-1')->post(route('backend.appraisal-cycles.assignments.store', $cycle), ['subject_person_ids' => $people->pluck('id')->values()->all(), 'manager_person_id' => $this->user('quan-ly-1')->person->id, 'self' => '1', 'due_date' => $cycle->end_date->format('Y-m-d')])->assertSessionHasNoErrors();
        $this->assertCount(0, $this->notices('quan-ly-1', 'appraisal_assigned'));
        $this->assertSame(2, DB::table('notifications')->count());
    }

    // ── Tên gọi, menu ─────────────────────────────────────────────────

    public function test_names_follow_the_deployment(): void
    {
        config(['reporting.scope_label' => 'Toàn doanh nghiệp', 'reporting.reviewer_label' => 'Phòng Nhân sự']);
        $this->assertSame('Phòng Nhân sự', RoleEnum::LaborDepartment->label());
        $this->assertStringContainsString('toàn doanh nghiệp', \App\Enums\PermissionEnum::LABOR_STATISTICS->label());

        $found = [];
        foreach (['app', 'resources/views', 'resources/js', 'resources/assets', 'config', 'Modules'] as $dir) {
            if (! is_dir(base_path($dir))) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                $path = str_replace(base_path() . '/', '', $file->getPathname());
                if (! preg_match('/\.(php|js)$/', $path) || preg_match('#node_modules|/dist/|Console/Commands|[Ss]eeders|/tests/#', $path)) {
                    continue;
                }
                $code = str_ends_with($path, '.php') && ! str_ends_with($path, '.blade.php')
                    ? implode('', array_map(fn ($t) => is_array($t) ? (in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $t[1]) : $t, token_get_all(file_get_contents($path = base_path($path)))))
                    : preg_replace(['#\{\{--.*?--\}\}#s', '#/\*.*?\*/#s', '#(?<!:)//.*$#m'], '', file_get_contents($path = base_path($path)));
                preg_match('/[Tt]oàn tỉnh|Sở Nội vụ|THUCHOCVN|Break-glass|Activity Log|Mã dòng:/u', $code, $hit) && $found[] = str_replace(base_path() . '/', '', $path) . ": {$hit[0]}";
            }
        }
        $this->assertSame([], $found);
    }

    public function test_menu_hides_personal_group_from_super_admin_and_folds_catalogs(): void
    {
        $admin = User::where('email', 'super-admin@system.local')->firstOrFail();
        $this->actingAs($admin);
        $groups = Navigation::groups($admin);
        $this->assertArrayNotHasKey('mine', $groups);
        $this->assertTrue($groups['catalogs']['collapsed']);

        $this->as('quan-ly-1')->get(route('backend.people.index'))->assertOk();
        $labels = collect(Navigation::groups(auth()->user()))->flatMap(fn ($group) => array_column($group['items'], 'label'));
        $this->assertContains('Nhân sự và vị trí', $labels);
        $this->assertArrayHasKey('mine', Navigation::groups($this->user('P01')));
    }
}

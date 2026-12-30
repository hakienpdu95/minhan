<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Models\RoleProfileIssue;
use Modules\RoleProfile\Support\SelectableCompetencies;
use Tests\TestCase;

/** Bản mô tả công việc trích từ văn bản: nạp nháp, rà soát từng điểm, chỉ cho hiệu lực khi xử lý hết. */
class JobDescriptionTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        // Nạp vào một tổ chức riêng để không phụ thuộc phần đã chỉnh trên máy.
        $data = json_decode(file_get_contents(base_path('spec/normalized/qd1089-chuan-hoa.json')), true);
        $data['document']['issued_by'] = 'Xã thử nghiệm bản mô tả';
        $data['framework'] = ['code' => 'T-KHUNG-XA', 'version' => 'v0.1', 'name' => 'Khung của xã thử nghiệm'];
        @mkdir(storage_path('framework/testing'), 0775, true);
        $this->file = 'storage/framework/testing/jd-' . getmypid() . '.json';
        file_put_contents(base_path($this->file), json_encode($data));
        $this->artisan("import:job-descriptions {$this->file}")->assertSuccessful();
        $this->organization = Organization::where('name', 'Xã thử nghiệm bản mô tả')->firstOrFail();
    }

    private string $file;

    protected function tearDown(): void
    {
        @unlink(base_path($this->file));
        parent::tearDown();
    }

    private function profile(string $code): RoleProfile
    {
        return RoleProfile::where('organization_id', $this->organization->id)->whereRelation('jobPosition', 'code', "UBNDXHG-{$code}")->firstOrFail();
    }

    private function resolve(RoleProfileIssue $issue, string $outcome, ?string $text = null, array $more = [])
    {
        return $this->actingAs($this->admin)->put(route('backend.role-profiles.issues.update', [$issue->role_profile_id, $issue]), ['outcome' => $outcome, 'new_text' => $text] + $more);
    }

    private function issue(RoleProfile $profile, string $field): RoleProfileIssue
    {
        return $profile->issues()->where('field', $field)->firstOrFail();
    }

    public function test_imports_every_position_as_draft_and_never_overwrites(): void
    {
        $profiles = RoleProfile::where('organization_id', $this->organization->id);
        $this->assertSame(39, (clone $profiles)->count());
        $this->assertSame(39, (clone $profiles)->where('status', 'draft')->count());
        $ids = (clone $profiles)->pluck('id');
        $this->assertSame(6 * 17 + 33 * 12 - 1, DB::table('role_profile_competencies')->whereIn('role_profile_id', $ids)->count()); // CMNV-29 trống mức ngoại ngữ
        $this->assertSame(0, RoleProfileIssue::whereIn('role_profile_id', $ids)->where('status', '!=', 'open')->count());

        $head = $this->profile('LĐQL-01');
        $this->assertCount(12, array_filter(array_intersect_key($head->job_description, RoleProfile::SECTIONS)));
        $this->assertSame(range(1, 9), $head->tasks->pluck('order_column')->all());
        $this->assertNotEmpty($head->tasks[0]->evaluation_criteria);

        $head->update(['responsibility_scope' => 'Đã sửa trên web']);
        $this->artisan("import:job-descriptions {$this->file}")->assertSuccessful();
        $this->assertSame(39, (clone $profiles)->count());
        $this->assertSame('Đã sửa trên web', $head->fresh()->responsibility_scope);
    }

    /** Mọi đoạn trích phải nằm đúng trong trường mà nút "Sửa" sẽ thay. */
    public function test_every_issue_with_a_field_can_be_applied(): void
    {
        $open = RoleProfileIssue::open()->with('roleProfile')->whereHas('roleProfile', fn ($q) => $q->where('organization_id', $this->organization->id))->whereNotNull('field')->where('field', '!=', 'position.code')->get();
        $this->assertGreaterThan(100, $open->count());
        foreach ($open as $issue) {
            $this->resolve($issue, 'changed', str_starts_with($issue->field, 'competencies.') ? '2 đến 4' : 'X')->assertSessionHasNoErrors();
        }
        $this->assertSame(0, RoleProfileIssue::whereKey($open->modelKeys())->open()->count());
    }

    public function test_change_replaces_only_the_quoted_text(): void
    {
        $profile = $this->profile('CMNV-28');
        $before  = $profile->responsibility_scope;
        $this->resolve($this->issue($profile, 'responsibility_scope'), 'changed', 'lĩnh vực quản lý nhà nước của xã', ['resolution_note' => 'CV 12'])->assertSessionHasNoErrors();
        $this->assertSame(str_replace('của phường', 'của xã', $before), $profile->fresh()->responsibility_scope);
        $done = $this->profile('CMNV-28')->issues()->where('status', 'changed')->sole();
        $this->assertSame([$this->admin->id, 'CV 12'], [$done->resolved_by, $done->resolution_note]);
        $this->resolve($done, 'kept')->assertSessionHasErrors('issue');
    }

    public function test_duplicate_code_must_be_reassigned_before_the_other_takes_it(): void
    {
        $accountant = $this->profile('CMNV-33');
        $cashier    = $this->profile('CMNV-33 (trùng, trang 160)');
        $this->resolve($this->issue($cashier, 'position.code'), 'kept')->assertSessionHasErrors('issue');
        $this->resolve($this->issue($accountant, 'position.code'), 'changed', 'UBNDXHG-CMNV-32')->assertSessionHasNoErrors();
        $this->resolve($this->issue($cashier, 'position.code'), 'kept')->assertSessionHasNoErrors();
        $this->assertSame('UBNDXHG-CMNV-33', $cashier->jobPosition->fresh()->code);
    }

    public function test_blank_level_is_added_and_shared_issue_resolved_everywhere(): void
    {
        $clerk = $this->profile('CMNV-29');
        $this->assertSame(11, $clerk->competencies()->count());
        $this->resolve($this->issue($clerk, 'competencies.NL-CHUNG-07'), 'changed', '02-Thg3')->assertSessionHasErrors('issue');
        $this->resolve($this->issue($clerk, 'competencies.NL-CHUNG-07'), 'changed', '1 đến 2')->assertSessionHasNoErrors();
        $this->assertSame(12, $clerk->competencies()->count());

        $shared = $this->issue($this->profile('CMNV-01'), 'competencies.NL-CHUNG-07');
        $this->resolve($shared, 'changed', '1 đến 2', ['everywhere' => 1])->assertSessionHasNoErrors();
        $mine = RoleProfileIssue::where('issue_key', $shared->issue_key)->whereHas('roleProfile', fn ($q) => $q->where('organization_id', $this->organization->id));
        $this->assertSame([32, 0], [(clone $mine)->count(), (clone $mine)->open()->count()]);
    }

    public function test_profile_cannot_take_effect_with_open_issues_even_through_a_new_version(): void
    {
        $profile = $this->profile('CMNV-28');
        $payload = ['status' => 'active', 'effective_from' => '2026-07-23'];
        $this->actingAs($this->admin)->put(route('backend.role-profiles.update', $profile), $payload)->assertSessionHasErrors('status');

        // Đang là bản nháp thì sửa thẳng, không tạo phiên bản. Bản đã ban hành còn điểm mở (dữ liệu cũ) thì điểm mở đi theo bản mới.
        $this->post(route('backend.role-profiles.new-version', $profile), ['change_reason' => 'Thử'])->assertSessionHasErrors('version');
        $profile->update(['status' => 'active', 'effective_from' => '2026-07-01']);
        $this->post(route('backend.role-profiles.new-version', $profile), ['change_reason' => 'Thử'])->assertSessionHasNoErrors();
        $copy = RoleProfile::where(['job_position_id' => $profile->job_position_id, 'version_no' => 2])->sole();
        $this->assertEquals($profile->job_description, $copy->job_description);
        $this->assertSame($profile->tasks->pluck('evaluation_criteria')->all(), $copy->tasks->pluck('evaluation_criteria')->all());
        $this->put(route('backend.role-profiles.update', $copy), $payload)->assertSessionHasErrors('status');

        $copy->issues()->update(['status' => 'kept']);
        $this->put(route('backend.role-profiles.update', $copy), $payload)->assertSessionHasNoErrors();
        $this->assertSame(RoleProfileStatus::Active, $copy->fresh()->status);
        $this->assertNotEmpty($copy->fresh()->job_description); // không gửi mục mô tả thì giữ nguyên
    }

    public function test_sections_and_tasks_are_editable_and_shown(): void
    {
        $profile = $this->profile('CMNV-04');
        $this->actingAs($this->admin)->put(route('backend.role-profiles.update', $profile), ['status' => 'draft', 'job_description' => ['education' => 'Đại học Luật', 'location' => '']])->assertSessionHasNoErrors();
        $this->assertSame('Đại học Luật', $profile->fresh()->job_description['education']);
        $this->assertArrayNotHasKey('location', $profile->fresh()->job_description);
        $this->assertArrayHasKey('authority', $profile->fresh()->job_description);
        $this->put(route('backend.role-profiles.update', $profile), ['status' => 'draft', 'job_description' => ['bad' => 'x']])->assertSessionHasErrors('job_description');

        $task = $profile->tasks[0];
        $this->put(route('backend.role-profiles.tasks.update', [$profile, $task]), ['name' => 'Tên mới', 'evaluation_criteria' => 'Tiêu chí mới'])->assertSessionHasNoErrors();
        $this->assertSame('Tiêu chí mới', $task->fresh()->evaluation_criteria);
        $this->put(route('backend.role-profiles.tasks.update', [$this->profile('CMNV-05'), $task]), ['name' => 'Sai hồ sơ'])->assertNotFound();

        $this->get(route('backend.role-profiles.edit', $profile))->assertOk()->assertSee('Điểm cần rà soát')->assertSee('Phụ lục II, trang 16–20')->assertSee('Đại học Luật');
        $this->getJson(route('backend.api.role-profiles', ['search' => 'CMNV-04', 'organization_id' => $this->organization->id]))->assertOk()->assertJsonPath('data.0.open_issues_count', $profile->issues()->count());
    }

    public function test_other_organization_cannot_resolve(): void
    {
        $manager = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $manager->forceFill(['two_factor_confirmed_at' => now()])->save();
        $issue = $this->profile('CMNV-28')->issues()->first();
        $this->actingAs($manager)->put(route('backend.role-profiles.issues.update', [$issue->role_profile_id, $issue]), ['outcome' => 'kept'])->assertForbidden();
    }

    public function test_framework_without_definitions_cannot_be_submitted(): void
    {
        $framework = CompetencyFramework::where('code', 'T-KHUNG-XA')->sole();
        $this->assertSame(17, $framework->frameworkCompetencies()->count());
        $this->assertStringContainsString('chưa có định nghĩa', implode(' ', $framework->missingForReview()));
        $this->assertSame('draft', $framework->status->value);
    }

    /** Tab Rà soát nêu mức đang ghi, và không mời sửa đoạn trích đã bị sửa tay. */
    public function test_review_tab_shows_current_value_and_only_possible_choices(): void
    {
        $profile = $this->profile('CMNV-16');
        $page    = fn ($profile) => $this->actingAs($this->admin)->get(route('backend.role-profiles.edit', $profile))->assertOk();
        $page($profile)->assertSee('Giữ mức này')->assertSee('Thực hành (mức 2/5): Thực hiện được công việc cơ bản')->assertSee('Thành thạo (mức 3/5): Làm việc độc lập')
            ->assertSee('Khung chưa mô tả riêng từng năng lực')->assertDontSee('L2 đến L3')->assertSee('Đã kiểm tra')->assertSee('Đã xử lý 0/2');

        $edited = $this->profile('CMNV-28');
        $page($edited)->assertDontSee('Đóng điểm này');
        $edited->update(['responsibility_scope' => 'Đã sửa tay']);
        $page($edited)->assertSee('Đóng điểm này');
        $this->resolve($this->issue($edited, 'responsibility_scope'), 'kept')->assertSessionHasNoErrors();

        $profile->issues()->update(['status' => 'kept']);
        $page($profile)->assertSee('Đã xử lý hết.')->assertSee('Sang Điều kiện đầu vào');
    }

    public function test_competencies_can_be_changed_only_on_a_draft(): void
    {
        $profile = $this->profile('CMNV-16');
        $row     = $profile->competencies()->whereRelation('competency', 'code', 'NL-CHUNG-01')->firstOrFail();
        $change  = fn (int $min, int $max, $on = null) => $this->actingAs($this->admin)->put(route('backend.role-profiles.competencies.update', [$on ?? $profile, $row]), ['min_level' => $min, 'target_level' => $max, 'is_mandatory' => 0]);

        $this->actingAs($this->admin)->get(route('backend.role-profiles.edit', $profile))->assertOk()->assertSee('Đổi mức');
        $change(3, 4)->assertSessionHasNoErrors()->assertSessionHas('success', 'Đã đổi mức "Đạo đức và bản lĩnh": từ Thực hành đến Thành thạo sang Thành thạo đến Chuyên gia.');
        $this->assertSame([3, 4, false], array_values($row->refresh()->only('min_level', 'target_level', 'is_mandatory')));
        $this->assertSame(12, $profile->competencies()->count());

        $change(4, 2)->assertSessionHasErrors('target_level');
        $change(1, 6)->assertSessionHasErrors('target_level');
        $change(1, 2, $this->profile('CMNV-01'))->assertNotFound();

        $spare = SelectableCompetencies::for($profile)->whereNotIn('id', $profile->competencies()->select('competency_id'))->firstOrFail();
        foreach (['active', 'retired'] as $status) {
            $profile->update(['status' => $status]);
            $change(1, 2)->assertSessionHasErrors('status');
            $this->delete(route('backend.role-profiles.competencies.destroy', [$profile, $row]))->assertSessionHasErrors('status');
            $this->post(route('backend.role-profiles.competencies.store', $profile), ['competency_id' => $spare->id, 'min_level' => 2, 'target_level' => 3])->assertSessionHasErrors('status');
            $this->get(route('backend.role-profiles.edit', $profile))->assertOk()->assertSee('Đạo đức và bản lĩnh')
                ->assertDontSee('Đổi mức')->assertDontSee('Thêm năng lực')->assertDontSee('Xóa yêu cầu năng lực này?');
        }
        $this->assertSame([3, 4], array_values($row->refresh()->only('min_level', 'target_level')));
        $this->assertSame(12, $profile->competencies()->count());
    }

    /** Hồ sơ của xã chỉ chọn trong khung của xã, không thấy khung tỉnh khác hay khung demo. */
    public function test_competencies_come_only_from_the_framework_the_profile_uses(): void
    {
        $profile = $this->profile('CMNV-16');
        $codes   = fn ($profile) => SelectableCompetencies::for($profile)->pluck('code')->map(fn ($code) => strtok($code, '-'))->unique()->values()->all();
        $this->assertSame(['NL'], $codes($profile));
        $foreign = Competency::where('code', 'PT-1.01')->firstOrFail();
        $this->actingAs($this->admin)->get(route('backend.role-profiles.edit', $profile))->assertOk()->assertDontSee('PT-1.01')->assertSee('NL-QL-01')->assertDontSee('SUA thành');
        $this->post(route('backend.role-profiles.competencies.store', $profile), ['competency_id' => $foreign->id, 'min_level' => 2, 'target_level' => 3])->assertSessionHasErrors('competency_id');

        // Khung ghi trên hồ sơ, không phụ thuộc năng lực đang có. Đổi khung khi còn năng lực ngoài khung mới thì phải xác nhận đúng số sẽ gỡ.
        $change = fn (string $code, int $remove = 0) => $this->put(route('backend.role-profiles.framework', $profile), ['framework_code' => $code, 'remove' => $remove]);
        $this->assertSame('T-KHUNG-XA', $profile->framework_code);
        $change('PT-KNL')->assertSessionHasErrors('framework_code');
        $change('KHONG-CO')->assertSessionHasErrors('framework_code');
        $total = $profile->competencies()->count();
        $change('PT-KNL', $total - 1)->assertSessionHasErrors('framework_code'); // danh sách đã khác lúc xác nhận
        $this->assertSame([$total, ['NL']], [$profile->competencies()->count(), $codes($profile->refresh())]);
        // Không ghi được nhật ký thì không gỡ gì, khung cũng giữ nguyên.
        $this->mock(\Modules\ActivityLog\Actions\WriteActivityLogAction::class)->shouldReceive('handle')->andThrow(new \RuntimeException('Hỏng nhật ký'));
        $change('PT-KNL', $total)->assertStatus(500);
        $this->app->forgetInstance(\Modules\ActivityLog\Actions\WriteActivityLogAction::class);
        $this->assertSame([$total, 'T-KHUNG-XA'], [$profile->competencies()->count(), $profile->refresh()->framework_code]);
        $change('T-KHUNG-XA')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($total, $profile->competencies()->count());
        $change('PT-KNL', $total)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $profile->competencies()->count());
        $log = DB::table('activity_log')->where(['subject_id' => $profile->id, 'action' => 'framework.changed'])->sole(); // gỡ gì phải tra lại được
        $this->assertSame($total, DB::table('activity_log_contexts')->where('log_id', $log->id)->where('key_name', 'like', 'removed.%.competency_label')->count());
        $this->assertSame(['PT'], $codes($profile->refresh()));

        // Hồ sơ cũ chưa ghi khung và không có năng lực: phải chọn khung trước.
        $profile->update(['framework_code' => null]);
        $this->assertSame([], $codes($profile));
        $this->get(route('backend.role-profiles.edit', $profile))->assertOk()->assertSee('Hồ sơ chưa chọn khung năng lực.')->assertSee('Lưu khung');
        $profile->update(['status' => 'active']);
        $change('PT-KNL')->assertSessionHasErrors('status');
    }

    /** Tab Mô tả và tab Ban hành lưu riêng: phần không gửi lên phải giữ nguyên. */
    public function test_each_tab_saves_only_its_own_fields(): void
    {
        $profile = $this->profile('CMNV-16');
        $profile->update(['effective_to' => '2030-01-01 00:00:00']);
        $profile->refresh();
        $url    = route('backend.role-profiles.update', $profile);
        $edit   = route('backend.role-profiles.edit', $profile);
        $keep   = ['status', 'effective_from', 'effective_to'];
        $before = $profile->only($keep);

        $this->actingAs($this->admin)->put($url, ['responsibility_scope' => 'Phạm vi mới', 'job_description' => ['rank' => 'Ngạch mới']])
            ->assertSessionHasNoErrors()->assertRedirect("{$edit}#mo-ta");
        $this->assertEquals($before, $profile->refresh()->only($keep));
        $this->assertSame(['Phạm vi mới', 'Ngạch mới'], [$profile->responsibility_scope, $profile->job_description['rank']]);
        $this->assertNotEmpty($profile->job_description['education']);

        $this->put($url, ['status' => 'draft', 'effective_from' => '2026-08-01', 'effective_to' => ''])->assertSessionHasNoErrors()->assertRedirect("{$edit}#ban-hanh");
        $this->assertSame(['Phạm vi mới', '2026-08-01', null], [$profile->refresh()->responsibility_scope, $profile->effective_from->toDateString(), $profile->effective_to]);
        $this->put($url, ['status' => 'draft', 'effective_to' => '2026-07-01'])->assertSessionHasErrors('effective_to');
        $this->put($url, ['status' => 'active'])->assertSessionHasErrors('status');
        $create = ['job_position_id' => $profile->job_position_id, 'organization_id' => $this->organization->id, 'framework_code' => 'T-KHUNG-XA'];
        $this->post(route('backend.role-profiles.store'), $create)->assertSessionHasErrors('job_position_id');

        $task = $profile->tasks()->firstOrFail();
        $this->put(route('backend.role-profiles.tasks.update', [$profile, $task]), ['name' => 'Tên mới'])
            ->assertSessionHasNoErrors()->assertRedirect("{$edit}#nhiem-vu");
        $this->assertSame('Tên mới', $task->refresh()->name);
    }
}

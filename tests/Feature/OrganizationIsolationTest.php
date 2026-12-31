<?php

namespace Tests\Feature;

use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\EmailMask;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\VoidAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Models\AppraisalAssignment;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Models\EvidenceVerification;
use Illuminate\Testing\TestResponse;
use Modules\GapAnalysis\Actions\RunGapAnalysisAction;
use Modules\GapAnalysis\Models\GapAnalysis;
use Modules\Organization\Services\MembershipSyncService;
use Modules\Twin\Models\TwinStateNode;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Đơn vị A không xem, không sửa được dữ liệu đánh giá của đơn vị B; nhật ký hỏng thì thay đổi phải hoàn tác. */
class OrganizationIsolationTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private Evidence $evidence;

    private Person $subject;

    private AppraisalAssignment $assignment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject    = Person::whereHas('user', fn ($q) => $q->where('email', 'nguyenvana@agroviet.test'))->firstOrFail();
        $this->evidence   = Evidence::where('person_id', $this->subject->id)->firstOrFail();
        $this->twinConsent($this->subject, Organization::findOrFail($this->evidence->organization_id));
        $this->assignment = AppraisalAssignment::where('subject_person_id', $this->subject->id)->firstOrFail();
        EvidenceVerification::where('evidence_id', $this->evidence->id)->update(['verification_status' => 'pending']);
    }

    private function user(string $email): User
    {
        $user = User::where('email', $email)->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        app(MembershipSyncService::class)->ensurePerson($user);

        return $user->fresh();
    }

    private function as(string $email): static
    {
        TenantContext::flush();

        return $this->actingAs($this->user($email));
    }

    /** Người này và minh chứng thuộc về đơn vị của người đánh giá, có đồng ý ở đơn vị đó. */
    private function moveToAssessor(): void
    {
        $organization = Organization::findOrFail($this->user('assessor@demo.test')->organization_id);
        $this->subject->memberships()->update(['organization_id' => $organization->id]);
        Evidence::where('person_id', $this->subject->id)->get()->each->update(['organization_id' => $organization->id]);
        $this->evidence->refresh();
        $this->twinConsent($this->subject, $organization);
    }

    private function verify(): TestResponse
    {
        return $this->post(route('backend.evidences.verification.store', $this->evidence), ['verification_status' => 'verified', 'verification_method' => 'manual_review']);
    }

    public function test_assessor_reaches_only_own_organization_or_assigned_people(): void
    {
        $mapping = EvidenceCriterionMapping::where('evidence_id', $this->evidence->id)->firstOrFail();
        $request = $this->evidence->clarificationRequests()->create(['requester_id' => $this->subject->id, 'request_type' => 'missing_file', 'title' => 'T', 'status' => 'open']);
        $this->as('assessor@demo.test');
        $this->get(route('backend.evidences.show', $this->evidence))->assertForbidden();
        $this->get(route('backend.evidences.download-all', $this->evidence))->assertForbidden();
        $this->get(route('backend.evidence-verifications.index'))->assertOk()->assertDontSee($this->evidence->title)->assertDontSee($this->subject->full_name);
        $this->verify()->assertForbidden();
        $this->post(route('backend.evidences.clarification-requests.store', $this->evidence), [])->assertForbidden();
        $this->post(route('backend.evidences.criterion-mappings.store', $this->evidence), [])->assertForbidden();
        $this->post(route('backend.criterion-mappings.reject', $mapping))->assertForbidden();
        $this->delete(route('backend.criterion-mappings.destroy', $mapping))->assertForbidden();
        $this->post(route('backend.clarification-requests.resolve', $request))->assertForbidden();
        $this->post(route('backend.clarification-requests.replies.store', $request), ['content' => 'x'])->assertForbidden();
        $this->assertSame(['pending', 'confirmed', 'open'], [$this->evidence->verification()->value('verification_status')->value, $mapping->fresh()->status->value, $request->fresh()->status->value]);

        // Được giao chấm với tư cách chuyên gia ngoài đơn vị thì xem được, hủy phiếu thì thôi.
        $form = app(StoreAppraisalAssignmentAction::class)->handle($this->assignment->cycle, new StoreAppraisalAssignmentData(
            $this->subject->id, $this->user('assessor@demo.test')->person->id, $this->assignment->role_profile_id, 'expert', $this->assignment->form->framework_version_id, $this->assignment->cycle->end_date->format('Y-m-d'),
        ))->form;
        $this->get(route('backend.evidences.show', $this->evidence))->assertOk();
        $this->assertDatabaseHas('activity_log', ['module' => 'evidence', 'action' => 'viewed', 'subject_id' => $this->evidence->id]);
        $this->get(route('backend.evidence-verifications.index'))->assertOk()->assertSee($this->evidence->title);
        app(VoidAppraisalFormAction::class)->handle($form->fresh());
        $this->get(route('backend.evidences.show', $this->evidence))->assertForbidden();

        $this->moveToAssessor(); // người này chuyển sang đơn vị của người đánh giá
        $this->as('assessor@demo.test')->get(route('backend.evidences.show', $this->evidence))->assertOk();
    }

    public function test_manager_cannot_touch_assignments_of_another_organization(): void
    {
        $manager = $this->user('org_manager@demo.test');
        $cycle   = AppraisalCycle::create(['organization_id' => $manager->organization_id, 'name' => 'Đợt của A', 'start_date' => now()->subDay(), 'end_date' => now()->addMonth(), 'status' => 'active']);
        $this->as('org_manager@demo.test');
        $this->delete(route('backend.appraisal-cycles.assignments.destroy', [$cycle, $this->assignment]))->assertNotFound();
        $this->delete(route('backend.appraisal-cycles.assignments.destroy', [$this->assignment->cycle, $this->assignment]))->assertForbidden();
        $this->assertNotSoftDeleted($this->assignment);
        $this->get(route('backend.appraisal-cycles.subjects.show', [$cycle, $this->subject]))->assertNotFound();

        $data = ['subject_person_id' => $this->subject->id, 'assessor_person_id' => $this->subject->id, 'role_profile_id' => $this->assignment->role_profile_id, 'assessment_method' => 'self',
            'framework_version_id' => $this->assignment->form->framework_version_id, 'due_date' => now()->addWeek()->format('Y-m-d')];
        $this->post(route('backend.appraisal-cycles.assignments.store', $cycle), $data)->assertSessionHasErrors('error');
        $this->assertSame(0, $cycle->assignments()->count());
    }

    public function test_owner_withdraws_instead_of_deleting_cited_evidence(): void
    {
        EvidenceVerification::where('evidence_id', $this->evidence->id)->update(['verification_status' => 'verified']);
        $mapping = EvidenceCriterionMapping::where('evidence_id', $this->evidence->id)->whereHas('citations')->firstOrFail();
        $status  = fn () => $this->evidence->verification()->value('verification_status')->value;
        $url     = route('backend.evidences.withdraw', $this->evidence);

        $this->as('assessor@demo.test')->post($url, ['reason' => 'x'])->assertForbidden();

        $this->as('nguyenvana@agroviet.test');
        $this->deleteJson(route('backend.evidences.destroy', $this->evidence))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'hãy thu hồi'));
        $this->delete(route('backend.criterion-mappings.destroy', $mapping))->assertSessionHasErrors('error');
        $this->assertNotSoftDeleted($this->evidence);

        $this->get(route('backend.evidences.show', $this->evidence))->assertOk()->assertSee('Thu hồi minh chứng');
        $this->post($url)->assertSessionHasErrors('reason');
        $this->withBrokenLog(fn () => $this->post($url, ['reason' => 'Nộp nhầm']));
        $this->assertSame('verified', $status());
        $this->post($url, ['reason' => 'Nộp nhầm'])->assertSessionHasNoErrors()->assertRedirect(route('backend.evidences.show', $this->evidence));
        $this->assertSame('revoked', $status());
        $this->assertDatabaseHas('evidence_state_transitions', ['evidence_id' => $this->evidence->id, 'to_status' => 'revoked', 'transition_reason' => 'Nộp nhầm']);
        $this->assertDatabaseHas('activity_log', ['module' => 'evidence', 'action' => 'withdrawn', 'subject_id' => $this->evidence->id]);
        $node = TwinStateNode::where('person_id', $this->subject->id)->where('competency_id', $mapping->criterion->proficiencyLevel->competencyVersion->competency_id)->firstOrFail();
        $this->assertTrue($node->currentSnapshot->has_invalidated_inputs);

        $this->post($url, ['reason' => 'Lần nữa'])->assertSessionHasErrors('error');
        $this->get(route('backend.evidences.show', $this->evidence))->assertOk()->assertDontSee('Thu hồi minh chứng');
    }

    public function test_withdrawn_evidence_cannot_be_verified_again(): void
    {
        $this->moveToAssessor();
        $status = fn () => $this->evidence->verification()->value('verification_status')->value;
        $url    = route('backend.evidences.verification.store', $this->evidence);

        // Người đánh giá tự thu hồi nhầm thì vẫn sửa lại được.
        $this->as('assessor@demo.test')->post($url, ['verification_status' => 'revoked', 'verification_method' => 'manual_review', 'transition_reason' => 'Nhầm'])->assertSessionHasNoErrors();
        $this->verify()->assertSessionHasNoErrors();
        $this->assertSame('verified', $status());

        $this->as('nguyenvana@agroviet.test')->post(route('backend.evidences.withdraw', $this->evidence), ['reason' => 'Nộp nhầm'])->assertSessionHasNoErrors();
        $history = $this->evidence->stateTransitions()->count();
        $node    = TwinStateNode::where('person_id', $this->subject->id)->whereHas('currentSnapshot', fn ($q) => $q->where('has_invalidated_inputs', true))->firstOrFail();

        $this->as('assessor@demo.test');
        foreach (['verified', 'partially_verified', 'pending', 'rejected', 'revoked', 'expired'] as $to) {
            $this->postJson($url, ['verification_status' => $to, 'verification_method' => 'manual_review', 'transition_reason' => 'x'])
                ->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'phải nộp bản mới'));
        }
        $this->from(route('backend.evidence-verifications.index'))->followingRedirects()->post($url, ['verification_status' => 'verified', 'verification_method' => 'manual_review'])->assertOk()->assertSee('phải nộp bản mới');
        $this->assertSame(['revoked', $history], [$status(), $this->evidence->stateTransitions()->count()]);
        $this->assertTrue($node->fresh()->currentSnapshot->has_invalidated_inputs);
        $this->get(route('backend.evidences.show', $this->evidence))->assertOk()->assertSee('không xác minh lại được');

        // Nộp lại là một minh chứng mới, xác minh riêng; bản cũ giữ nguyên.
        $this->as('nguyenvana@agroviet.test')->get(route('backend.evidences.create', ['resubmit_of' => $this->evidence->id]))->assertOk();
        $new = Evidence::create(['resubmitted_from_evidence_id' => $this->evidence->id, 'intake_status' => 'format_checked'] + $this->evidence->only(['person_id', 'organization_id', 'evidence_source_id', 'title', 'evidence_category', 'received_at']));
        $this->as('assessor@demo.test')->postJson(route('backend.evidences.verification.store', $new), ['verification_status' => 'verified', 'verification_method' => 'manual_review'])->assertRedirect();
        $this->assertSame(['verified', 'revoked'], [$new->verification()->value('verification_status')->value, $status()]);
    }

    public function test_scored_cycle_and_assignment_are_refused_on_screen(): void
    {
        $cycle = $this->assignment->cycle;
        $this->as('tranthib@agroviet.test');
        $this->delete(route('backend.appraisal-cycles.assignments.destroy', [$cycle, $this->assignment]))->assertSessionHasErrors('error');
        $this->deleteJson(route('backend.appraisal-cycles.destroy', $cycle))->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'đã chốt'));
        $this->assertNotSoftDeleted($this->assignment);
        $this->assertNotSoftDeleted($cycle);
        $this->get(route('backend.appraisal-cycles.edit', $cycle))->assertOk();
    }

    public function test_old_logs_are_masked(): void
    {
        $id = DB::table('activity_log')->insertGetId(['log_name' => 'T', 'description' => 'Tạo tài khoản: nguoicu@demo.test', 'attribute_changes' => '{"attributes":{"name":"Người cũ","email":"nguoicu@demo.test"}}', 'created_at' => now(), 'updated_at' => now()]);
        $migration = require base_path('Modules/ActivityLog/database/migrations/2026_12_31_110100_mask_emails_in_old_activity_logs.php');
        foreach ([1, 2] as $_) {
            $migration->up();
            $row = DB::table('activity_log')->find($id);
            $this->assertSame('Tạo tài khoản: ng***@demo.test', $row->description);
            $this->assertEquals(['attributes' => ['name' => 'Người cũ', 'email' => 'ng***@demo.test']], json_decode($row->attribute_changes, true));
        }
    }

    public function test_unused_web_api_is_closed(): void
    {
        $this->as('business_admin@demo.test');
        foreach (['users', 'users/options', 'roleprofiles', 'rulesengines'] as $path) {
            $this->getJson("/api/v1/{$path}")->assertNotFound();
            $this->postJson("/api/v1/{$path}")->assertNotFound();
        }
        $this->assertFalse(Route::has('api.users.options')); // không màn hình nào gọi nên đã gỡ
    }

    public function test_account_log_masks_email(): void
    {
        $this->assertSame(['do***@x.vn', 'a***@x.vn', '***@x.vn', null], array_map(EmailMask::of(...), ['dohang@x.vn', 'ab@x.vn', 'a@x.vn', null]));
        $user = User::where('email', 'individual@demo.test')->firstOrFail();
        $user->update(['email' => 'nguoimoi@demo.test']);
        $user->delete();
        DB::transaction(fn () => ActivityLogger::record('User', 'thu', $user, ['email' => 'nguoimoi@demo.test']));
        $logs = DB::table('activity_log')->where('subject_id', $user->id)->orderByDesc('id')->limit(3)->get();
        $this->assertCount(3, $logs);
        $text = $logs->toJson() . DB::table('activity_log_contexts')->orderByDesc('id')->limit(3)->get()->toJson();
        $this->assertStringContainsString('ng***@demo.test', $text);
        $this->assertStringNotContainsString('nguoimoi@', $text);
        $this->assertStringNotContainsString('individual@', $text);
    }

    public function test_change_is_rolled_back_when_the_log_fails(): void
    {
        $this->moveToAssessor(); // người này chuyển sang đơn vị của người đánh giá
        $this->as('assessor@demo.test');
        $this->withBrokenLog(fn () => $this->verify());
        $this->assertSame('pending', $this->evidence->verification()->value('verification_status')->value);

        $this->as('tranthib@agroviet.test');
        $this->assignment->form()->update(['status' => 'draft']);
        $this->withBrokenLog(fn () => $this->delete(route('backend.appraisal-cycles.assignments.destroy', [$this->assignment->cycle, $this->assignment])));
        $this->assertNotSoftDeleted($this->assignment);
        $this->assignment->form()->update(['status' => 'completed']);

        $this->subject->memberships()->update(['organization_id' => $this->assignment->cycle->organization_id, 'position_id' => $this->assignment->roleProfile->job_position_id]);
        $count = GapAnalysis::count();
        $this->withBrokenLog(function () {
            try {
                app(RunGapAnalysisAction::class)->handle($this->subject->fresh(), $this->assignment->roleProfile);
            } catch (\Throwable $e) {
                $this->assertStringContainsString('Hỏng nhật ký', $e->getMessage() . $e->getPrevious()?->getMessage());

                return TestResponse::fromBaseResponse(response('', 500));
            }
            $this->fail('Không ghi được nhật ký mà vẫn lưu.');
        });
        $this->assertSame($count, GapAnalysis::count());

        $form = $this->assignment->form;
        $this->withBrokenLog(fn () => $this->post(route('backend.appraisal-forms.void', $form)));
        $this->assertSame('completed', $form->fresh()->status->value);
    }
}

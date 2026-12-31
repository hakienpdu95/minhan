<?php

namespace Tests\Feature;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use App\Models\Candidate;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Enums\RoleProfileStatus as Status;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use RuntimeException;
use Tests\TestCase;

/** Cho một phiên bản hồ sơ vị trí hiệu lực thì phiên bản cũ của cùng (vị trí, tổ chức) tự thu hồi. */
class RoleProfileActivationTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    private JobPosition $position;

    private Organization $organization;

    private RoleProfile $old;

    private RoleProfile $new;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::where('email', 'admin@system.local')->firstOrFail();
        $this->admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($this->admin);
        $this->organization = Organization::create(['name' => 'Tổ chức A', 'status' => 'active']);
        $this->position     = JobPosition::create(['name' => 'Vị trí dùng chung', 'code' => 'T-CHUNG', 'sector_type' => 'common', 'status' => 'active']);
        $this->old          = $this->profile($this->organization, Status::Active, '2026-01-01');
        $this->new          = $this->profile($this->organization, Status::Draft, null, $this->old);
    }

    private function profile(Organization $organization, Status $status, ?string $from = null, ?RoleProfile $source = null): RoleProfile
    {
        return RoleProfile::create(['job_position_id' => $this->position->id, 'organization_id' => $organization->id, 'status' => $status, 'effective_from' => $from, 'source_profile_id' => $source?->id]);
    }

    private function change(RoleProfile $profile, string $status, array $more = [])
    {
        return $this->put(route('backend.role-profiles.update', $profile), ['status' => $status] + $more);
    }

    public function test_previous_version_of_same_position_and_organization_is_retired(): void
    {
        $this->get(route('backend.role-profiles.edit', $this->new))->assertOk()->assertSee('Phiên bản v1 đang dùng sẽ bị thu hồi.');
        $this->change($this->new, 'active', ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Phiên bản v2 đã có hiệu lực. Đã thu hồi phiên bản v1.');

        $this->assertSame([Status::Active, Status::Retired], [$this->new->refresh()->status, $this->old->refresh()->status]);
        $this->assertSame(today()->subDay()->toDateString(), $this->old->effective_to->toDateString());
        $this->assertSame('2026-01-01', $this->old->effective_from->toDateString());
        // Đã thu hồi là trạng thái cuối.
        $this->change($this->old, 'active')->assertSessionHasErrors('status');
        $this->get(route('backend.role-profiles.edit', $this->old))->assertOk();
    }

    public function test_other_organization_with_the_same_position_is_untouched(): void
    {
        $other = $this->profile(Organization::create(['name' => 'Tổ chức B', 'status' => 'active']), Status::Active, '2026-01-01');
        $this->change($this->new, 'active')->assertSessionHasNoErrors();
        $this->assertSame(Status::Retired, $this->old->refresh()->status);
        $this->assertSame([Status::Active, null], [$other->refresh()->status, $other->effective_to]);
    }

    public function test_everything_rolls_back_when_a_step_fails(): void
    {
        $retired = false;
        RoleProfile::updating(function (RoleProfile $profile) use (&$retired) {
            if ($profile->is($this->new)) {
                $retired = RoleProfile::find($this->old->id)->status === Status::Retired; // bản cũ đã ghi trong giao dịch
                throw new RuntimeException('Lỗi giữa chừng');
            }
        });
        $this->change($this->new, 'active')->assertStatus(500);
        $this->assertTrue($retired);
        $this->assertSame([Status::Active, null], [$this->old->refresh()->status, $this->old->effective_to]);
        $this->assertSame([Status::Draft, null], [$this->new->refresh()->status, $this->new->effective_from]);
    }

    public function test_future_or_overlapping_date_is_refused_and_keeps_current_version(): void
    {
        foreach ([today()->addDay()->toDateString(), '2026-01-01', '2025-12-31'] as $date) {
            $this->change($this->new, 'active', ['effective_from' => $date])->assertSessionHasErrors('effective_from');
        }
        $this->assertSame([Status::Active, Status::Draft], [$this->old->refresh()->status, $this->new->refresh()->status]);
    }

    public function test_history_keeps_the_retired_version_but_new_work_cannot_pick_it(): void
    {
        foreach ([$this->old, $this->new] as $profile) {
            $profile->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Sức khỏe tốt', 'confirmed_by' => $this->admin->id, 'confirmed_at' => now()]);
        }
        $candidate = Candidate::register(['role_profile_id' => $this->old->id, 'applied_on' => '2026-06-01', 'created_by' => $this->admin->id]);
        $this->change($this->new, 'active')->assertSessionHasNoErrors();

        $this->assertSame($this->old->id, $candidate->refresh()->role_profile_id);
        $this->get(route('backend.candidates.show', $candidate))->assertOk()->assertSee('Sức khỏe tốt');
        $page = $this->get(route('backend.candidates.index'))->assertOk();
        $this->assertTrue($page->viewData('profiles')->contains($this->old));
        $this->assertFalse($page->viewData('selectable')->contains($this->old));
        $this->assertTrue($page->viewData('selectable')->contains($this->new));
        $this->post(route('backend.candidates.store'), ['role_profile_id' => $this->old->id, 'applied_on' => '2026-06-01'])->assertNotFound();
    }

    /** Bản đã ban hành chỉ để xem: mọi đường ghi đều bị từ chối, dữ liệu giữ nguyên. */
    public function test_published_version_is_read_only(): void
    {
        $this->old->update(['responsibility_scope' => 'Phạm vi gốc']);
        $task  = $this->old->tasks()->create(['name' => 'Nhiệm vụ gốc']);
        $need  = $this->old->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Điều kiện gốc']);
        $route = fn (string $name, $item = null) => route("backend.role-profiles.{$name}", array_filter([$this->old, $item]));

        foreach ([Status::Active, Status::Retired] as $status) {
            $this->old->update(['status' => $status]);
            $this->put($route('update'), ['responsibility_scope' => 'Sửa lén'])->assertSessionHasErrors('status');
            $this->put($route('update'), ['job_description' => ['rank' => 'Sửa lén']])->assertSessionHasErrors('status');
            $this->put($route('update'), ['status' => $status->value, 'effective_from' => '2025-01-01'])->assertSessionHasErrors('status');
            $this->post($route('tasks.store'), ['name' => 'Thêm lén'])->assertSessionHasErrors('status');
            $this->put($route('tasks.update', $task), ['name' => 'Sửa lén'])->assertSessionHasErrors('status');
            $this->delete($route('tasks.destroy', $task))->assertSessionHasErrors('status');
            $this->post($route('requirements.store'), ['type' => 'other', 'level' => 'mandatory', 'name' => 'Thêm lén'])->assertSessionHasErrors('status');
            $this->post($route('requirements.confirm', $need))->assertSessionHasErrors('status');
            $this->delete($route('requirements.destroy', $need))->assertSessionHasErrors('requirement');
            $page = $this->get($route('edit'))->assertOk()->assertSee('Phạm vi gốc')->assertSee('Nhiệm vụ gốc')->assertSee('Điều kiện gốc')->assertSee('Chưa xác nhận');
            foreach (['Lưu mô tả', 'Thêm nhiệm vụ', 'Lưu nhiệm vụ', 'Xóa điều kiện này?', 'name="min_months"'] as $text) {
                $page->assertDontSee($text, false);
            }
        }
        $this->old->refresh();
        $this->assertSame(['Phạm vi gốc', '2026-01-01'], [$this->old->responsibility_scope, $this->old->effective_from->toDateString()]);
        $this->assertSame(['Nhiệm vụ gốc'], $this->old->tasks()->pluck('name')->all());
        $this->assertNull($this->old->requirements()->sole()->confirmed_at);

        // Đường sửa đúng: phiên bản mới chép đủ nội dung và sửa được.
        $this->new->delete();
        $this->post($route('new-version'), ['change_reason' => 'Bổ sung nhiệm vụ'])->assertRedirect()->assertSessionHasNoErrors();
        $copy = RoleProfile::where(['job_position_id' => $this->position->id, 'version_no' => 3])->sole(); // số 2 của bản đã xóa không dùng lại
        $this->put(route('backend.role-profiles.tasks.update', [$copy, $copy->tasks()->sole()]), ['name' => 'Đã sửa'])->assertSessionHasNoErrors();
        $this->delete(route('backend.role-profiles.tasks.destroy', [$this->new, $copy->tasks()->sole()]))->assertNotFound(); // nhiệm vụ của hồ sơ khác
    }

    public function test_only_drafts_can_be_deleted(): void
    {
        $url  = fn (RoleProfile $profile) => route('backend.role-profiles.destroy', $profile);
        $rows = fn () => collect($this->getJson(route('backend.api.role-profiles', ['search' => 'T-CHUNG']))->assertOk()->json('data'))->pluck('can_delete', 'id');
        // Người của chính đơn vị đó: policy báo rõ lý do.
        $manager = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $manager->forceFill(['two_factor_confirmed_at' => now(), 'organization_id' => $this->organization->id])->save();
        setPermissionsTeamId($this->organization->id);
        $manager->assignRole('business_admin');
        $this->actingAs($manager);
        foreach ([Status::Active, Status::Retired] as $status) {
            $this->old->update(['status' => $status]);
            $this->delete($url($this->old))->assertForbidden();
            $this->deleteJson($url($this->old))->assertForbidden()->assertJsonPath('message', RoleProfile::UNDELETABLE);
            $this->get(route('backend.role-profiles.edit', $this->old))->assertOk()->assertDontSee('Xóa phiên bản này');
        }
        // Quản trị cao nhất đi qua mọi policy nhưng vẫn không xóa được.
        $super = User::where('email', 'super-admin@system.local')->firstOrFail();
        $super->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($super)->delete($url($this->old))->assertSessionHasErrors('status');
        $this->deleteJson($url($this->old))->assertUnprocessable();
        $this->assertSame([$this->old->id => false, $this->new->id => true], $rows()->only([$this->old->id, $this->new->id])->sortKeys()->all());
        $this->assertNotSoftDeleted($this->old);

        // Bản nháp xóa được, nhưng nhật ký hỏng thì không xóa.
        $this->actingAs($this->admin);
        $this->withBrokenLog(fn () => $this->delete($url($this->new)));
        $this->assertNotSoftDeleted($this->new);
        $this->delete($url($this->new))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSoftDeleted($this->new);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $this->new->id, 'action' => 'version.deleted']);
    }

    /** Bản đầu tiên không có bản nguồn vẫn ban hành được. */
    public function test_first_version_without_a_source_can_be_activated(): void
    {
        $first = $this->profile(Organization::create(['name' => 'Tổ chức B', 'status' => 'active']), Status::Draft);
        $this->change($first, 'active')->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([1, null, Status::Active], [$first->refresh()->version_no, $first->source_profile_id, $first->status]);
    }

    /** Lỗi trùng khóa (1062) thành thông báo đọc được, không thành trang lỗi 500. */
    public function test_duplicate_key_becomes_a_readable_message(): void
    {
        RoleProfile::updating(function (RoleProfile $profile) {
            if ($profile->is($this->new) && $profile->isDirty('status')) {
                DB::table('role_profiles')->where('id', $this->old->id)->update(['status' => 'active']); // như có người khác vừa ban hành
            }
        });
        $this->change($this->new, 'active')->assertSessionHasErrors(['status' => 'Vị trí này vừa có phiên bản khác được tạo hoặc ban hành. Tải lại trang rồi thử lại.']);
        $this->assertSame([Status::Active, Status::Draft], [$this->old->refresh()->status, $this->new->refresh()->status]);
    }

    public function test_activation_is_logged_with_the_replaced_version(): void
    {
        $this->change($this->new, 'active')->assertSessionHasNoErrors();
        $log = DB::table('activity_log')->where(['subject_id' => $this->new->id, 'action' => 'status.active'])->sole();
        $this->assertSame($this->old->version, DB::table('activity_log_contexts')->where(['log_id' => $log->id, 'key_name' => 'replaces.0'])->value('val_string'));
    }

    /** Mỗi (vị trí, tổ chức) tối đa một bản nháp và một bản hiệu lực, chặn ở cả ứng dụng lẫn CSDL. */
    public function test_only_one_draft_and_one_active_version(): void
    {
        $url = route('backend.role-profiles.new-version', $this->old);
        $this->post($url, ['change_reason' => 'Bản thứ hai'])->assertSessionHasErrors('version');
        $this->get(route('backend.role-profiles.edit', $this->old))->assertOk()->assertSee('Mở bản nháp v2')->assertDontSee('Tạo phiên bản mới');
        $this->get(route('backend.role-profiles.edit', $this->new))->assertOk()->assertDontSee('Mở bản nháp')->assertDontSee('Tạo phiên bản mới');
        foreach ([Status::Draft, Status::Active] as $status) {
            try {
                $this->profile($this->organization, $status);
                $this->fail("CSDL cho hai bản {$status->value}");
            } catch (UniqueConstraintViolationException) {
            }
        }
        $this->new->delete();
        $this->post($url, [])->assertSessionHasErrors('change_reason');
        $this->post($url, ['change_reason' => 'Đổi yêu cầu'])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_two_organizations_number_their_versions_separately(): void
    {
        $other = Organization::create(['name' => 'Tổ chức B', 'status' => 'active']);
        $this->post(route('backend.role-profiles.store'), $data = ['job_position_id' => $this->position->id, 'organization_id' => $other->id, 'framework_code' => 'PT-KNL'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['v1', $this->admin->id, null], array_values(RoleProfile::where('organization_id', $other->id)->sole()->only(['version', 'created_by', 'source_profile_id'])));
        $this->post(route('backend.role-profiles.store'), $data)->assertSessionHasErrors('job_position_id'); // đã có hồ sơ thì tạo phiên bản, không tạo hồ sơ thứ hai
    }

    public function test_draft_not_based_on_the_latest_issued_version_cannot_be_activated(): void
    {
        $this->new->update(['source_profile_id' => null]);
        $this->change($this->new, 'active')->assertSessionHasErrors('status');
        $this->assertSame([Status::Active, Status::Draft], [$this->old->refresh()->status, $this->new->refresh()->status]);
        $this->new->update(['source_profile_id' => $this->old->id]);
        $this->change($this->old, 'retired')->assertSessionHasNoErrors(); // thu hồi giữa chừng thì bản nguồn vẫn là bản ban hành gần nhất
        $this->change($this->new, 'active', ['effective_from' => today()->toDateString()])->assertSessionHasNoErrors();
    }

    public function test_new_version_comes_from_the_version_in_force_and_drops_confirmations(): void
    {
        $this->old->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Sức khỏe tốt', 'confirmed_by' => $this->admin->id, 'confirmed_at' => now()]);
        $this->change($this->new, 'active')->assertSessionHasNoErrors(); // v1 thu hồi, v2 hiệu lực
        $this->new->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Có xe máy', 'confirmed_by' => $this->admin->id, 'confirmed_at' => now()]);
        $this->post(route('backend.role-profiles.new-version', $this->old), ['change_reason' => 'Cập nhật'])->assertRedirect()->assertSessionHasNoErrors(); // bấm từ v1 vẫn chép từ v2
        $copy = RoleProfile::where(['organization_id' => $this->organization->id, 'version_no' => 3])->sole();
        $need = $copy->requirements()->sole();
        $this->assertSame([$this->new->id, 'Cập nhật', $this->admin->id], [$copy->source_profile_id, $copy->change_reason, $copy->created_by]);
        $this->assertSame(['Có xe máy', null, null], [$need->name, $need->confirmed_by, $need->confirmed_at]);
        $this->assertNotNull($this->new->requirements()->sole()->confirmed_at);

        // Thu hồi hết thì vẫn tạo tiếp được từ bản ban hành gần nhất.
        $copy->delete();
        $this->change($this->new, 'retired')->assertSessionHasNoErrors();
        $this->post(route('backend.role-profiles.new-version', $this->old), ['change_reason' => 'Dùng lại'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame($this->new->id, RoleProfile::where(['organization_id' => $this->organization->id, 'version_no' => 4])->sole()->source_profile_id);
    }

    public function test_unconfirmed_requirement_blocks_activation(): void
    {
        $need = $this->new->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Sức khỏe tốt']);
        $this->change($this->new, 'active')->assertSessionHasErrors('status');
        $this->assertSame(Status::Active, $this->old->refresh()->status);
        $this->post(route('backend.role-profiles.requirements.confirm', [$this->new, $need]))->assertSessionHasNoErrors();
        $this->change($this->new, 'active')->assertSessionHasNoErrors();
    }
}

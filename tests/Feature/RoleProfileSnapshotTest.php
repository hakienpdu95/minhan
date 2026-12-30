<?php

namespace Tests\Feature;

use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RoleProfile\Support\SelectableCompetencies;
use Tests\TestCase;

/** Ban hành thì nội dung được chụp lại và không đổi nữa; bản sau so được với bản trước. */
class RoleProfileSnapshotTest extends TestCase
{
    use DatabaseTransactions;

    private JobPosition $position;

    private RoleProfile $first;

    /** @var \Illuminate\Support\Collection<int, Competency> */
    private $standards;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $admin->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($admin);
        $organization    = Organization::create(['name' => 'Tổ chức A', 'status' => 'active']);
        $this->position  = JobPosition::create(['name' => 'Vị trí gốc', 'code' => 'T-GOC', 'sector_type' => 'common', 'status' => 'active']);
        $this->first     = RoleProfile::create(['job_position_id' => $this->position->id, 'organization_id' => $organization->id, 'framework_code' => 'PT-KNL', 'status' => 'draft',
            'responsibility_scope' => 'Phạm vi cũ', 'job_description' => ['rank' => "Chuyên viên\nLoại A1", 'location' => 'Trụ sở']]);
        $this->standards = SelectableCompetencies::for($this->first)->orderBy('code')->limit(3)->get();
        foreach ($this->standards->take(2) as $item) {
            $this->first->competencies()->create(['competency_id' => $item->id, 'competency_label' => $item->name, 'min_level' => 2, 'target_level' => 3]);
        }
        foreach (['Soạn báo cáo', 'Trực tiếp dân', 'Lưu hồ sơ'] as $i => $name) {
            $this->first->tasks()->create(['name' => $name, 'expected_output' => "Kết quả {$i}", 'order_column' => $i + 1]);
        }
        $this->first->requirements()->create(['type' => 'experience', 'level' => 'mandatory', 'min_months' => 12, 'confirmed_by' => $admin->id, 'confirmed_at' => now()]);
        $this->first->requirements()->create(['type' => 'other', 'level' => 'mandatory', 'name' => 'Sức khỏe tốt', 'confirmed_by' => $admin->id, 'confirmed_at' => now()]);
    }

    private function issue(RoleProfile $profile): RoleProfile
    {
        $this->put(route('backend.role-profiles.update', $profile), ['status' => 'active', 'effective_from' => today()->toDateString()])->assertRedirect()->assertSessionHasNoErrors();

        return $profile->refresh();
    }

    private function next(): RoleProfile
    {
        // v2 phải có hiệu lực sau v1.
        DB::table('role_profiles')->where('id', $this->first->id)->update(['effective_from' => today()->subMonth()]);
        $this->post(route('backend.role-profiles.new-version', $this->first), ['change_reason' => 'Đổi yêu cầu'])->assertRedirect()->assertSessionHasNoErrors();

        return RoleProfile::where('source_profile_id', $this->first->id)->sole();
    }

    private function page(RoleProfile $profile)
    {
        return $this->get(route('backend.role-profiles.edit', $profile))->assertOk();
    }

    public function test_first_version_has_nothing_to_compare_with(): void
    {
        $text = 'Phiên bản khởi tạo, chưa có bản trước để so sánh.';
        $this->assertNull($this->page($this->first)->assertSee($text)->viewData('changes'));
        $this->assertNull($this->first->published_snapshot);
        $this->page($this->issue($this->first))->assertSee($text)->assertSee('nội dung đã lưu lúc ban hành');
    }

    public function test_second_version_lists_what_changed(): void
    {
        $this->issue($this->first);
        $draft = $this->next();
        $this->assertNull($draft->published_snapshot);
        $this->assertSame([], $this->page($draft)->assertSee('Chưa có thay đổi nào.')->viewData('changes'));

        // Lưu lại nguyên nội dung từ ô nhập (xuống dòng kiểu \r\n) không phải là thay đổi.
        $this->put(route('backend.role-profiles.update', $draft), ['responsibility_scope' => 'Phạm vi cũ ', 'job_description' => ['rank' => "Chuyên viên\r\nLoại A1"]])->assertSessionHasNoErrors();
        $this->assertSame([], $this->page($draft)->viewData('changes'));

        $draft->refresh()->update(['responsibility_scope' => 'Phạm vi mới', 'job_description' => ['rank' => "Chuyên viên\nLoại A1", 'authority' => 'Ký nháy']]);
        [$one, $two, $three] = $draft->tasks()->get()->all();
        $one->update(['name' => 'Soạn báo cáo quý', 'expected_output' => 'Kết quả khác']); // đổi cả tên lẫn nội dung vẫn là sửa
        $two->delete();
        $draft->tasks()->create(['name' => 'Chuyển đổi số']);
        $draft->competencies()->where('competency_id', $this->standards[0]->id)->sole()->update(['target_level' => 4]);
        $draft->competencies()->where('competency_id', $this->standards[1]->id)->delete();
        $draft->competencies()->create(['competency_id' => $this->standards[2]->id, 'competency_label' => $this->standards[2]->name, 'min_level' => 1, 'target_level' => 2, 'is_mandatory' => false]);
        $draft->requirements()->where('type', 'experience')->sole()->delete();
        $draft->requirements()->create(['type' => 'experience', 'level' => 'mandatory', 'min_months' => 24]);
        $draft->requirements()->where('type', 'other')->sole()->delete();

        $page    = $this->page($draft)->assertSee('Thay đổi so với bản trước (v1)');
        $changes = $page->viewData('changes');
        $brief   = array_map(fn ($items) => array_map(fn ($item) => "{$item['kind']} {$item['name']}", $items), $changes);
        $this->assertEqualsCanonicalizing(['changed Phạm vi trách nhiệm', 'removed Địa điểm làm việc', 'added Phạm vi quyền hạn'], $brief['Thông tin chung']);
        $this->assertSame(['changed Soạn báo cáo quý', 'added Chuyển đổi số', 'removed Trực tiếp dân'], $brief['Nhiệm vụ']);
        $this->assertEqualsCanonicalizing(["changed {$this->standards[0]->name}", "added {$this->standards[2]->name}", "removed {$this->standards[1]->name}"], $brief['Năng lực']);
        $this->assertSame(['changed Kinh nghiệm: Ít nhất 24 tháng làm việc', 'removed Điều kiện khác: Sức khỏe tốt'], $brief['Điều kiện đầu vào']);
        $level = collect($changes['Năng lực'])->firstWhere('kind', 'changed')['fields'];
        $this->assertSame([['label' => 'Mức cần đạt', 'old' => 'Thực hành đến Thành thạo', 'new' => 'Thực hành đến Chuyên gia']], $level);
        $page->assertSeeInOrder(['Soạn báo cáo quý', 'Kết quả 0', 'Kết quả khác', 'Trực tiếp dân']);

        // Đoạn nhiều dòng chỉ thêm một dòng thì chỉ nêu dòng đó.
        $draft->refresh()->update(['job_description' => ['rank' => "Chuyên viên\nLoại A1\nLoại A2"] + $draft->job_description]);
        $this->page($draft)->assertSee('Thêm đoạn')->assertSee('Loại A2')->assertDontSee('Bỏ đoạn');
        $draft->update(['job_description' => ['rank' => "Chuyên viên\nLoại A1"] + $draft->job_description]);

        // Ban hành v2 rồi vẫn xem được thay đổi, kể cả khi v1 đã thu hồi.
        $draft->requirements()->update(['confirmed_by' => auth()->id(), 'confirmed_at' => now()]);
        $this->assertSame($changes, $this->page($this->issue($draft))->viewData('changes'));
    }

    public function test_issued_content_survives_renames_and_cannot_be_rewritten(): void
    {
        $this->issue($this->first);
        $framework = SelectableCompetencies::frameworks($this->first)->sole();
        $saved     = $this->first->published_snapshot;
        $this->assertSame(['T-GOC', 'Vị trí gốc'], [$this->first->position_code_snapshot, $this->first->position_name_snapshot]);
        $this->assertSame(['Tổ chức A', [$framework->version], 1, 'Phạm vi cũ', 3, 2, 2], [$saved['organization']['name'], array_column($saved['frameworks'], 'version'), $saved['version_no'],
            $saved['responsibility_scope'], count($saved['tasks']), count($saved['competencies']), count($saved['requirements'])]);
        $this->assertSame([2, 3, 'Thực hành đến Thành thạo'], [$saved['competencies'][0]['min_level'], $saved['competencies'][0]['target_level'], $saved['competencies'][0]['levels']]);
        $this->assertSame(auth()->id(), $saved['issued_by']['id']);

        $name = $this->standards[0]->name;
        $this->position->update(['name' => 'Vị trí đổi tên', 'code' => 'T-MOI']);
        $this->standards[0]->update(['name' => 'Năng lực đổi tên']);
        $this->first->organization->update(['name' => 'Tổ chức đổi tên']);
        $this->assertSame($saved, $this->first->refresh()->published_snapshot);
        $this->page($this->first)->assertSee('Vị trí gốc')->assertSee('T-GOC')->assertSee('Tổ chức A')->assertSee($name)->assertDontSee('Vị trí đổi tên')->assertDontSee('Năng lực đổi tên');

        // Bản nháp sau dùng tên mới, và nêu rõ là đã đổi.
        $draft = $this->next();
        $page  = $this->page($draft)->assertSee('Vị trí đổi tên');
        $this->assertSame(['Tên vị trí', 'Mã vị trí', 'Tổ chức'], array_column($page->viewData('changes')['Thông tin chung'], 'name'));
        $this->assertSame([['label' => 'Tên', 'old' => $name, 'new' => 'Năng lực đổi tên']], $page->viewData('changes')['Năng lực'][0]['fields']);

        foreach (['published_snapshot' => '{}', 'position_name_snapshot' => 'Sửa lén', 'position_code_snapshot' => null] as $column => $value) {
            try {
                DB::table('role_profiles')->where('id', $this->first->id)->update([$column => $value]);
                $this->fail("Sửa được {$column}");
            } catch (QueryException $e) {
                $this->assertStringContainsString('khong duoc sua', $e->getMessage());
            }
        }
        // Thu hồi vẫn được và không đụng tới bản chụp.
        $this->put(route('backend.role-profiles.update', $this->first), ['status' => 'retired'])->assertSessionHasNoErrors();
        $this->assertSame([$saved, 'retired'], [$this->first->refresh()->published_snapshot, $this->first->status->value]);
    }

    /** Bản ban hành trước khi có bản chụp: vẫn xem được, vẫn làm bản nguồn được. */
    public function test_version_issued_before_snapshots_existed(): void
    {
        $this->first->update(['status' => 'active']);
        $this->page($this->first)->assertSee('chưa lưu nội dung lúc ban hành')->assertSee('Vị trí gốc');
        $draft = $this->next();
        $this->assertSame([], $this->page($draft)->assertSee('v1 chưa lưu nội dung lúc ban hành')->viewData('changes'));
        $draft->requirements()->update(['confirmed_by' => auth()->id(), 'confirmed_at' => now()]);
        $this->assertNotNull($this->issue($draft)->published_snapshot);
        $this->assertNull($this->first->refresh()->published_snapshot);
    }
}

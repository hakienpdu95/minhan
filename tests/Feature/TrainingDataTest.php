<?php

namespace Tests\Feature;

use App\Enums\DataSourceType;
use App\Enums\EducationLevel;
use App\Enums\TrainingDataStatus as Status;
use App\Models\AcademicMajor;
use App\Models\DataSource;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Services\Import\TrainingDataImporter;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Ngành đang dạy, chỉ tiêu, tốt nghiệp, thiết bị. Chạy trên DB dev, chỉ rollback bằng transaction. */
class TrainingDataTest extends TestCase
{
    use DatabaseTransactions;

    private User $staff;

    private Organization $org;

    private Organization $other;

    private ReportingPeriod $period;

    private DataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff  = $this->user('training_center');
        $this->org    = Organization::findOrFail($this->staff->organization_id);
        $this->other  = Organization::where('id', '!=', $this->org->id)->where('is_system', false)->firstOrFail();
        $this->period = ReportingPeriod::create(['code' => 'TEST-DT', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->refresh();
        $this->source = DataSource::create(['code' => 'TEST-DT', 'name' => 'T', 'source_type' => DataSourceType::Mock]);
        DB::table('organizations')->where('id', $this->org->id)->update(['tax_code' => '9999999999']);
        $this->actingAs($this->staff);
    }

    private function user(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    private function major(string $code = '480201', string $level = 'college'): AcademicMajor
    {
        return AcademicMajor::where('code', $code)->where('education_level', $level)->firstOrFail();
    }

    private function foreignRow(): TrainingOffering
    {
        return TrainingOffering::create(['organization_id' => $this->other->id, 'period_id' => $this->period->id, 'academic_major_id' => $this->major()->id, 'enrollment_quota' => 77, 'data_source_id' => $this->source->id]);
    }

    private function import(string $type, string $content): array
    {
        $file = tempnam(sys_get_temp_dir(), 'dt');
        file_put_contents($file, $content);
        try {
            $b = app(TrainingDataImporter::class)->import($type, $this->source, $this->period, $file, now());

            return [$b->rows_created, $b->rows_updated, $b->rows_duplicate, $b->rows_error];
        } finally {
            unlink($file);
        }
    }

    public function test_training_center_manages_offerings_of_its_own_organization(): void
    {
        $foreign = $this->foreignRow();
        $url     = route('backend.training-data.store', 'offerings');
        $row     = ['period_id' => $this->period->id, 'academic_major_id' => $this->major()->id];

        $this->post($url, [...$row, 'enrollment_quota' => -1])->assertSessionHasErrors('enrollment_quota');
        $this->post($url, ['period_id' => $this->period->id])->assertSessionHasErrors('academic_major_id');
        $group = AcademicMajor::where('major_level', 2)->firstOrFail();
        $this->post($url, [...$row, 'academic_major_id' => $group->id])->assertSessionHasErrors();
        $this->post($url, [...$row, 'job_category_id' => JobCategory::where('level_depth', 2)->value('id')])->assertSessionHasErrors();
        // organization_id gửi kèm bị bỏ qua.
        $this->post($url, [...$row, 'organization_id' => $this->other->id, 'enrollment_quota' => 0])->assertSessionHasNoErrors();
        $mine = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->where('organization_id', $this->org->id)->sole();
        $this->assertSame([0, null, $this->staff->id], [$mine->enrollment_quota, $mine->graduates, $mine->entered_by]);
        $this->post($url, $row)->assertSessionHasErrors();

        $edit = fn ($r) => route('backend.training-data.update', ['offerings', $r]);
        $this->put($edit($mine), ['enrollment_quota' => 60, 'graduates' => 90, 'job_category_id' => JobCategory::where('code', '2511')->value('id')])->assertSessionHasNoErrors();
        $this->put($edit($foreign), ['enrollment_quota' => 1])->assertNotFound();
        $this->delete(route('backend.training-data.destroy', ['offerings', $foreign]))->assertNotFound();
        $this->assertSame(77, TrainingOffering::withoutTenant()->find($foreign->id)->enrollment_quota);

        $page = $this->get(route('backend.training-data.index', ['period' => $this->period->id]))->assertOk();
        $page->assertSee('480201, Cao đẳng')->assertSee('2511')->assertDontSee($this->other->name);
        $this->assertSame(['60', '90'], [(string) $page->viewData('groups')['all']->a, (string) $page->viewData('groups')['all']->b]);
        $this->get(route('backend.training-data.edit', ['offerings', $foreign]))->assertNotFound();
        $this->get(route('backend.training-data.edit', ['offerings', $mine]))->assertOk()->assertSee('training-form');

        $this->delete(route('backend.training-data.destroy', ['offerings', $mine]))->assertSessionHasNoErrors();
        $this->assertNull(TrainingOffering::withoutTenant()->find($mine->id));
        $logged = DB::table('activity_log')->where('subject_id', $mine->id)->pluck('action')->all();
        $this->assertEqualsCanonicalizing(['training_offerings.created', 'training_offerings.updated', 'training_offerings.deleted'], $logged);
    }

    public function test_equipment_rules(): void
    {
        $url = route('backend.training-data.store', 'equipment');
        $row = ['period_id' => $this->period->id, 'quantity' => 5];
        $this->post($url, [...$row, 'name' => 'Máy cưa', 'usable_quantity' => 6])->assertSessionHasErrors();
        $this->post($url, [...$row, 'name' => ' máy  cưa ', 'usable_quantity' => 5])->assertSessionHasNoErrors();
        $this->post($url, [...$row, 'name' => 'Máy cưa'])->assertSessionHasErrors();
        $this->post($url, [...$row, 'name' => 'Máy cửa', 'academic_major_id' => $this->major()->id])->assertSessionHasNoErrors(); // khác dấu là thiết bị khác
        $this->assertEqualsCanonicalizing(['Máy cưa', 'Máy cửa'], TrainingEquipment::withoutTenant()->where('period_id', $this->period->id)->pluck('name')->all());
        $this->get(route('backend.training-data.index', ['type' => 'equipment', 'period' => $this->period->id]))->assertOk()->assertSee('Dùng chung');

        $saw = TrainingEquipment::withoutTenant()->where('period_id', $this->period->id)->where('name', 'Máy cưa')->sole();
        $this->put(route('backend.training-data.update', ['equipment', $saw]), ['name' => 'Máy cửa', 'quantity' => 5])->assertSessionHasErrors();
        $this->expectException(\Illuminate\Database\QueryException::class); // CSDL cũng chặn
        DB::table('training_equipment')->where('id', $saw->id)->update(['usable_quantity' => 9]);
    }

    public function test_roles_and_locked_period(): void
    {
        $mine = TrainingOffering::create(['organization_id' => $this->org->id, 'period_id' => $this->period->id, 'academic_major_id' => $this->major()->id, 'enrollment_quota' => 5, 'data_source_id' => $this->source->id]);
        $this->foreignRow();
        $index = route('backend.training-data.index', ['period' => $this->period->id]);
        $store = route('backend.training-data.store', 'offerings');
        $new   = ['period_id' => $this->period->id, 'academic_major_id' => $this->major('7480104', 'bachelor')->id];

        // Sở Nội vụ: xem toàn tỉnh, không sửa số. Vai trò mượn tạm từ tài khoản individual.
        $sworn = $this->user('individual');
        app(PermissionRegistrar::class)->setPermissionsTeamId($sworn->organization_id);
        $sworn->syncRoles(['labor_department']);
        $this->actingAs($sworn->fresh())->get($index)->assertOk()->assertSee($this->other->name)->assertSee($this->org->name)->assertDontSee('Thêm ngành');
        $this->get(route('backend.training-data.create', 'offerings'))->assertForbidden();
        $this->post($store, $new)->assertForbidden();
        $this->delete(route('backend.training-data.destroy', ['offerings', $mine]))->assertForbidden();

        $this->actingAs($this->user('assessor'))->get($index)->assertForbidden();
        $this->actingAs($this->user('business_admin'))->get($index)->assertOk()->assertSee(route('backend.training-data.create', ['type' => 'offerings', 'period' => $this->period->id]), false)->assertDontSee($this->other->name);

        $super = User::whereHas('roles', fn ($q) => $q->where('name', 'super-admin'))->first();
        if ($super) {
            $super->forceFill(['two_factor_confirmed_at' => now()])->save();
            $this->actingAs($super)->get($index)->assertOk()->assertSee($this->other->name);
            $this->post($store, $new)->assertSessionHasErrors('organization_id');
            $this->post($store, [...$new, 'organization_id' => $this->other->id])->assertSessionHasNoErrors();
            $this->assertSame(2, TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->where('organization_id', $this->other->id)->count());
        }

        $this->period->submit($this->user('business_admin'));
        $this->actingAs($this->staff);
        $this->get($index)->assertOk()->assertDontSee('Thêm ngành');
        $this->get(route('backend.training-data.create', ['type' => 'offerings', 'period' => $this->period->id]))->assertOk()->assertSee('Kỳ này không nhận số liệu');
        $this->put(route('backend.training-data.update', ['offerings', $mine]), ['enrollment_quota' => 6])->assertSessionHasErrors();
        $this->delete(route('backend.training-data.destroy', ['offerings', $mine]))->assertSessionHasErrors();
        $this->assertSame(5, TrainingOffering::withoutTenant()->find($mine->id)->enrollment_quota);
    }

    public function test_labor_department_confirms_and_locks_rows(): void
    {
        $sworn = $this->user('individual');
        app(PermissionRegistrar::class)->setPermissionsTeamId($sworn->organization_id);
        $sworn->syncRoles(['labor_department']);
        $sworn   = $sworn->fresh();
        $index   = route('backend.training-data.index', ['period' => $this->period->id]);
        $confirm = route('backend.training-data.confirm', 'offerings');
        $foreign = $this->foreignRow();
        $head    = "tax_code,education_level,major_code,enrollment_quota\n";
        $this->import('offerings', $head . '9999999999,college,480201,60');
        $mine   = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->where('organization_id', $this->org->id)->sole();
        $update = route('backend.training-data.update', ['offerings', $mine]);
        $this->put($update, ['enrollment_quota' => 61])->assertSessionHasNoErrors();

        // Người nhập và quản trị nghiệp vụ không có quyền xác nhận hay mở lại.
        foreach ([$this->staff, $this->user('business_admin'), $this->user('regulator')] as $user) {
            $this->actingAs($user)->post($confirm, ['ids' => [$mine->id]])->assertForbidden();
            $this->post(route('backend.training-data.reopen', ['offerings', $mine]))->assertForbidden();
        }
        $this->actingAs($sworn)->get($index)->assertOk()->assertSee('confirm-form')->assertDontSee('training-form');
        $this->post($confirm, [])->assertSessionHasErrors('ids');
        $this->post($confirm, ['ids' => [$mine->id, $foreign->id]])->assertSessionHasNoErrors();
        $this->assertSame([Status::Confirmed, $sworn->id], [$mine->refresh()->status, $mine->confirmed_by]);
        // Một dòng đã xác nhận trong lô thì cả lô không được xác nhận.
        $new = TrainingOffering::create(['organization_id' => $this->org->id, 'period_id' => $this->period->id, 'academic_major_id' => $this->major('7480104', 'bachelor')->id, 'data_source_id' => $this->source->id])->refresh();
        $this->post($confirm, ['ids' => [$new->id, $mine->id]])->assertSessionHasErrors();
        $this->assertSame(Status::Pending, $new->refresh()->status);
        $this->assertSame([$new->id], $this->get($index . '&status=cho_xac_nhan')->viewData('rows')->modelKeys());

        // Đã xác nhận: không sửa, xóa hay nạp đè; số giống hệt thì vẫn tính là trùng.
        $this->actingAs($this->staff)->put($update, ['enrollment_quota' => 62])->assertSessionHasErrors();
        $this->delete(route('backend.training-data.destroy', ['offerings', $mine]))->assertSessionHasErrors();
        $this->get(route('backend.training-data.edit', ['offerings', $mine]))->assertRedirect(route('backend.training-data.show', ['offerings', $mine]));
        $this->assertSame([0, 0, 0, 1], $this->import('offerings', $head . '9999999999,college,480201,63'));
        $this->assertSame([0, 0, 1, 0], $this->import('offerings', $head . '9999999999,college,480201,61'));
        $this->assertSame(61, $mine->refresh()->enrollment_quota);

        $this->actingAs($sworn)->post(route('backend.training-data.reopen', ['offerings', $mine]))->assertSessionHasNoErrors();
        $this->assertSame([Status::Pending, null, null], [$mine->refresh()->status, $mine->confirmed_by, $mine->confirmed_at]);
        $this->actingAs($this->staff)->put($update, ['enrollment_quota' => 62])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['training_offerings.updated', 'training_offerings.confirmed', 'training_offerings.reopened', 'training_offerings.updated'],
            DB::table('activity_log')->where('subject_id', $mine->id)->pluck('action')->all());

        $this->period->submit($this->user('business_admin'));
        $this->actingAs($sworn)->post($confirm, ['ids' => [$mine->id]])->assertSessionHasErrors();
        $this->get($index)->assertDontSee('confirm-form');
    }

    public function test_confirmer_must_differ_even_for_super_admin(): void
    {
        $super = User::where('email', 'super-admin@system.local')->firstOrFail();
        $super->forceFill(['two_factor_confirmed_at' => now()])->save();
        $row = TrainingEquipment::create(['organization_id' => $this->org->id, 'period_id' => $this->period->id, 'name' => 'Máy tiện', 'quantity' => 3, 'data_source_id' => $this->source->id, 'entered_by' => $super->id])->refresh();
        $confirm = route('backend.training-data.confirm', 'equipment');
        $this->actingAs($super)->post($confirm, ['ids' => [$row->id]])->assertSessionHasErrors();
        $row->update(['entered_by' => $this->staff->id]);
        $this->post($confirm, ['ids' => [$row->id]])->assertSessionHasNoErrors();
        $this->expectException(\Illuminate\Database\QueryException::class); // CSDL cũng chặn
        DB::table('training_equipment')->where('id', $row->id)->update(['entered_by' => $super->id]);
    }

    public function test_csv_templates_and_strict_columns(): void
    {
        foreach (['offerings' => 'nganh-dang-day', 'equipment' => 'thiet-bi-thuc-hanh'] as $type => $name) {
            $csv = file_get_contents(base_path("docs/mau-nap-csv/{$name}.csv"));
            [, $columns, $optional] = TrainingDataImporter::TYPES[$type];
            $this->assertEqualsCanonicalizing([...$columns, ...$optional], explode(',', trim(substr(strtok($csv, "\n"), 3))));
            $this->assertSame([2, 0, 0, 0], $this->import($type, $csv));
            $this->assertSame([0, 0, 2, 0], $this->import($type, $csv . "\n"));
        }

        $head = "tax_code,education_level,major_code,enrollment_quota,graduates\n";
        // Ô trống giữ nguyên số cũ; bốn dòng sau sai mã ngành, thiếu trình độ, số âm, sai mã số thuế.
        $this->assertSame([0, 1, 0, 4], $this->import('offerings', $head . implode("\n", [
            '9999999999,college,480201,,50', '9999999999,college,000000,1,1', '9999999999,,480201,1,1', '9999999999,college,480201,-1,1', '1,college,480201,1,1',
        ])));
        $row = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->where('academic_major_id', $this->major()->id)->sole();
        $this->assertSame([60, 50], [$row->enrollment_quota, $row->graduates]);
        // Cùng ngành hai số khác nhau trong file.
        $this->assertSame([0, 1, 0, 1], $this->import('offerings', $head . "9999999999,college,480201,61,50\n9999999999,college,480201,62,50"));

        // Số của file khác nguồn không bị ghi đè sau khi sửa tay.
        $this->put(route('backend.training-data.update', ['offerings', $row]), ['enrollment_quota' => 70, 'graduates' => 50])->assertSessionHasNoErrors();
        $this->assertSame([0, 0, 0, 1], $this->import('offerings', $head . '9999999999,college,480201,63,50'));

        $this->expectException(DomainException::class);
        $this->import('offerings', "tax_code,education_level,major_code,enrolment_quota\n9999999999,college,480201,5");
    }

    public function test_major_search_covers_every_level(): void
    {
        $texts = collect($this->getJson(route('backend.api.academic-majors.options', ['q' => 'Hệ thống thông tin', 'level' => 'any']))->assertOk()->json())->pluck('text');
        $this->assertTrue($texts->contains(fn ($t) => str_contains($t, EducationLevel::Bachelor->label())) && $texts->contains(fn ($t) => str_contains($t, EducationLevel::Intermediate->label())));
    }

    public function test_list_form_and_detail_are_separate_pages(): void
    {
        $url  = fn (string $page, mixed ...$param) => route("backend.training-data.{$page}", $param);
        $new  = fn (string $type) => route('backend.training-data.create', ['type' => $type, 'period' => $this->period->id]);
        $find = fn (string $model) => $model::withoutTenant()->where('period_id', $this->period->id)->where('organization_id', $this->org->id)->sole();
        $list = route('backend.training-data.index', ['period' => $this->period->id]);
        $this->get($list)->assertOk()->assertDontSee('training-form')->assertSee($new('offerings'), false);
        $this->get($new('offerings'))->assertOk()->assertSee('name="enrollment_quota"', false);

        $row = ['period_id' => $this->period->id, 'academic_major_id' => $this->major()->id, 'enrollment_quota' => 60];
        $this->post($url('store', 'offerings'), $row)->assertRedirect($url('show', 'offerings', $offering = $find(TrainingOffering::class)));
        // Khai trùng: dẫn tới dòng đã có. Thiết bị nhập tiếp thì giữ ngành sử dụng.
        $this->from($new('offerings'))->post($url('store', 'offerings'), $row);
        $this->get($new('offerings'))->assertSee('Mở dòng đã có')->assertSee($url('show', 'offerings', $offering), false);
        $machine = ['period_id' => $this->period->id, 'academic_major_id' => $this->major()->id, 'name' => 'Máy đo', 'quantity' => 4, 'next' => 'another'];
        $this->post($url('store', 'equipment'), $machine)->assertRedirect($new('equipment'));
        $this->get($new('equipment'))->assertSee('value="' . $this->major()->id . '" selected', false);
        $this->from($new('equipment'))->post($url('store', 'equipment'), [...$machine, 'name' => ' máy  đo']);
        $this->get($new('equipment'))->assertSee($url('show', 'equipment', $equipment = $find(TrainingEquipment::class)), false);

        // Hai trang chi tiết dẫn sang nhau; ngành chưa gắn nghề vào nhóm riêng.
        $this->get($url('show', 'offerings', $offering))->assertOk()->assertSee('4, chưa kiểm kê')->assertSee($url('show', 'equipment', $equipment), false)->assertSee('Chưa gắn nghề thì');
        $this->get($url('show', 'equipment', $equipment))->assertOk()->assertSee('Chỉ tiêu 60')->assertSee($url('show', 'offerings', $offering), false);
        $this->get($url('show', 'equipment', $offering->id))->assertNotFound();
        $page = $this->get($list . '&gap=1')->assertOk();
        $this->assertSame([1, [$offering->id]], [(int) $page->viewData('groups')['gap']->n, $page->viewData('rows')->modelKeys()]);
        $this->put($url('update', 'offerings', $offering), ['enrollment_quota' => 60, 'job_category_id' => JobCategory::where('code', '2511')->value('id')])->assertRedirect($url('show', 'offerings', $offering));
        $this->assertCount(0, $this->get($list . '&gap=1')->viewData('rows'));
    }

    public function test_detail_shows_changes_and_only_allowed_actions(): void
    {
        $link    = fn (string $page, $record) => route("backend.training-data.{$page}", ['offerings', $record]);
        $foreign = $this->foreignRow();
        $before  = ReportingPeriod::create(['code' => 'TEST-DT0', 'name' => 'Kỳ trước', 'starts_on' => '2019-01-01', 'ends_on' => '2019-12-31']);
        foreach ([[$before, 50], [$this->period, 60]] as [$period, $quota]) {
            $this->post(route('backend.training-data.store', 'offerings'), ['period_id' => $period->id, 'academic_major_id' => $this->major()->id, 'enrollment_quota' => $quota])->assertSessionHasNoErrors();
        }
        $mine = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->where('organization_id', $this->org->id)->sole();
        $this->put($link('update', $mine), ['enrollment_quota' => 65, 'graduates' => 40]);
        $this->get($link('show', $mine))->assertOk()->assertSee('chỉ tiêu tuyển sinh từ 60 thành 65, số tốt nghiệp từ trống thành 40')->assertSee(': 50, tăng 15')
            ->assertSee($link('edit', $mine), false)->assertDontSee('btn-success', false);
        $this->get($link('show', $foreign))->assertNotFound();

        $sworn = $this->user('individual');
        app(PermissionRegistrar::class)->setPermissionsTeamId($sworn->organization_id);
        $sworn->syncRoles(['labor_department']);
        $this->actingAs($sworn->fresh())->get($link('show', $mine))->assertOk()->assertSee('btn-success', false)->assertSee($link('show', $foreign), false)->assertDontSee($link('edit', $mine), false);
        $this->get($link('edit', $mine))->assertForbidden();
        $this->post(route('backend.training-data.confirm', 'offerings'), ['ids' => [$mine->id]])->assertSessionHasNoErrors();
        $this->get($link('show', $mine))->assertSee($link('reopen', $mine), false)->assertDontSee('btn-success', false);
        $this->get($link('show', $foreign))->assertOk()->assertDontSee('Xem dòng chờ tiếp theo');
        $this->actingAs($this->staff)->get($link('show', $mine))->assertOk()->assertDontSee($link('edit', $mine), false)->assertDontSee($link('reopen', $mine), false);
    }
}

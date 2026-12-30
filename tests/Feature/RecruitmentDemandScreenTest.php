<?php

namespace Tests\Feature;

use App\Models\DataSource;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Chạy trên DB dev; chỉ rollback bằng transaction, KHÔNG dùng RefreshDatabase. */
class RecruitmentDemandScreenTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private array $wards;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = ReportingPeriod::create(['code' => 'TEST-B8', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31']);
        $this->wards  = Ward::where('province_code', '25')->orderBy('ward_code')->limit(3)->pluck('ward_code')->all();
    }

    private function as(string $name): static
    {
        $user = $this->account($name);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->actingAs($user);
    }

    private function account(string $role): User
    {
        $manager = User::where('email', 'org_manager@demo.test')->firstOrFail();
        if ($user = User::where('email', "{$role}@demo.test")->first()) {
            return $user;
        }
        $user = User::create(['name' => $role, 'email' => "{$role}@demo.test", 'password' => 'x', 'organization_id' => $manager->organization_id, 'email_verified_at' => now()]);
        setPermissionsTeamId($manager->organization_id);

        $user->assignRole($role);

        return $user->fresh();
    }

    /** Người vừa nhập vừa có quyền xác nhận (quản trị gán thêm), để kiểm tra quy tắc hai người. */
    private function grantConfirm(): void
    {
        $user = $this->account('business_admin');
        setPermissionsTeamId($user->organization_id);
        $user->givePermissionTo('demand.confirm');
    }

    private function add(int $ward = 0, array $data = [])
    {
        return $this->post(route('backend.recruitment-demands.store'), [
            'period_id' => $this->period->id, 'job_category_id' => JobCategory::where('code', '2152')->value('id'),
            'ward_code' => $this->wards[$ward], 'quantity' => 10, ...$data,
        ]);
    }

    private function rows()
    {
        return RecruitmentDemand::withoutTenant()->with(['organization', 'dataSource'])->where('period_id', $this->period->id)->orderBy('created_at')->orderBy('id')->get();
    }

    private function link(string $action, RecruitmentDemand $demand): string
    {
        return route("backend.recruitment-demands.{$action}", $demand->id);
    }

    public function test_enter_confirm_reopen_cancel(): void
    {
        $this->as('org_manager');
        $this->add()->assertSessionHasNoErrors();
        $this->add()->assertSessionHasErrors();                                   // trùng nghề, xã
        $this->add(1, ['quantity' => 0])->assertSessionHasErrors('quantity');
        $this->add(1, ['job_category_id' => JobCategory::where('level_depth', 2)->value('id')])->assertSessionHasErrors();
        $this->add(1)->assertSessionHasNoErrors();
        [$a, $b] = $this->rows();
        $this->assertSame([$a->organization->slug, $a->dataSource->code], ['demo', 'DOANH-NGHIEP']);

        $this->put($this->link('update', $a), ['quantity' => 12])->assertSessionHasNoErrors();
        $this->assertSame(12, $a->fresh()->quantity);
        $this->post(route('backend.recruitment-demands.confirm'), ['ids' => [$a->id]])->assertForbidden();
        $this->get(route('backend.recruitment-demands.index', ['period' => $this->period->id]))->assertOk()->assertDontSee('Xác nhận dòng đã chọn');

        $this->as('business_admin')->post(route('backend.recruitment-demands.confirm'), ['ids' => [$a->id]])->assertForbidden();
        $this->as('labor_department')->post(route('backend.recruitment-demands.confirm'), ['ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(['da_xac_nhan', 'da_xac_nhan'], $this->rows()->map(fn ($d) => $d->status->value)->all());
        $this->assertDatabaseHas('activity_log', ['action' => 'recruitment_demand.confirmed', 'subject_id' => $a->id]);
        $this->put($this->link('update', $a), ['quantity' => 5])->assertForbidden(); // người thẩm định không sửa số
        $this->as('org_manager')->put($this->link('update', $a), ['quantity' => 5])->assertSessionHasErrors();

        $this->as('org_manager')->post($this->link('cancel', $a))->assertForbidden();
        $this->as('labor_department')->post($this->link('reopen', $a))->assertSessionHasNoErrors();
        $this->as('org_manager')->post($this->link('cancel', $a))->assertSessionHasNoErrors();
        $this->as('labor_department');
        // Một dòng đã hủy trong nhóm: không dòng nào được xác nhận.
        $this->post($this->link('reopen', $b));
        $this->post(route('backend.recruitment-demands.confirm'), ['ids' => [$b->id, $a->id]])->assertSessionHasErrors();
        $this->assertSame('du_kien', $b->fresh()->status->value);
    }

    public function test_nobody_confirms_a_number_they_entered(): void
    {
        $confirm = fn (RecruitmentDemand $d) => $this->post(route('backend.recruitment-demands.confirm'), ['ids' => [$d->id]]);
        $index   = route('backend.recruitment-demands.index', ['period' => $this->period->id]);

        $this->grantConfirm();
        $this->as('business_admin')->add();
        $demand = $this->rows()->sole();
        $this->get($index)->assertSee('Bạn nhập, cần người khác xác nhận');
        $confirm($demand)->assertSessionHasErrors();
        $this->assertSame('du_kien', $demand->fresh()->status->value);

        // Người khác sửa số thì số mới là của họ; người nhập ban đầu xác nhận được, cho tới khi tự sửa lại.
        $this->as('org_manager')->put($this->link('update', $demand), ['quantity' => 11]);
        $this->as('business_admin');
        $confirm($demand)->assertSessionHasNoErrors();
        $this->post($this->link('reopen', $demand));
        $this->put($this->link('update', $demand), ['quantity' => 12])->assertSessionHasNoErrors();
        $confirm($demand)->assertSessionHasErrors();

        $id = User::where('email', 'business_admin@demo.test')->value('id');
        $this->expectException(\Illuminate\Database\QueryException::class); // CSDL cũng chặn
        \Illuminate\Support\Facades\DB::table('recruitment_demands')->where('id', $demand->id)
            ->update(['status' => 'da_xac_nhan', 'confirmed_by' => $id, 'confirmed_at' => now()]);
    }

    public function test_access_scope_and_closed_period(): void
    {
        $index = route('backend.recruitment-demands.index', ['period' => $this->period->id]);
        $this->as('regulator')->get($index)->assertForbidden();
        $this->grantConfirm();

        $foreign = RecruitmentDemand::create([
            'organization_id' => Organization::where('is_system', true)->value('id'), 'period_id' => $this->period->id, 'quantity' => 7777,
            'job_category_id' => JobCategory::where('code', '2152')->value('id'), 'ward_code' => $this->wards[2],
            'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id'),
        ]);
        $this->as('org_manager')->add();
        $this->as('business_admin');
        $mine = $this->rows()->firstWhere('quantity', 10);
        $this->get($index)->assertOk()->assertSee('2152')->assertDontSee('7777')->assertDontSee('7.777');
        $this->put($this->link('update', $foreign), ['quantity' => 1])->assertNotFound();
        $this->post(route('backend.recruitment-demands.confirm'), ['ids' => [$mine->id, $foreign->id]])->assertNotFound();
        $this->assertSame('du_kien', $mine->fresh()->status->value);

        $this->period->submit(User::where('email', 'business_admin@demo.test')->firstOrFail());
        $this->add(1)->assertSessionHasErrors();
        $this->put($this->link('update', $mine), ['quantity' => 5])->assertSessionHasErrors();
        $this->get($index)->assertOk()->assertSee('Chỉ xem, không sửa được số liệu');
    }

    public function test_list_form_and_detail_are_separate_pages(): void
    {
        $url  = fn (string $page, mixed $param = []) => route("backend.recruitment-demands.{$page}", $param);
        $list = $url('index', ['period' => $this->period->id]);
        $this->as('org_manager')->get($list)->assertOk()->assertDontSee('name="quantity"', false)->assertSee($url('create', ['period' => $this->period->id]), false);
        $this->get($url('create', ['period' => $this->period->id]))->assertOk()->assertSee('name="quantity"', false)->assertSee('name="province_code"', false);

        // Lưu xong mở trang chi tiết; "thêm nghề khác" thì quay lại biểu mẫu và giữ nơi làm việc.
        $this->add()->assertRedirect($url('show', $first = $this->rows()->sole()));
        $another = $this->add(1, ['next' => 'another', 'province_code' => '25'])->assertRedirect($url('create', ['period' => $this->period->id]));
        $this->get($another->headers->get('Location'))->assertSee('value="' . $this->wards[1] . '" selected', false);

        // Khai trùng: dẫn tới dòng đã có.
        $this->from($url('create', ['period' => $this->period->id]))->add();
        $this->get($url('create', ['period' => $this->period->id]))->assertSee('Mở nhu cầu đã có')->assertSee($url('show', $first), false);

        // Số ở ô nhóm và lọc theo nhóm.
        $this->post($url('cancel', $first));
        $page = $this->get($list . '&status=huy')->assertOk();
        $this->assertSame([$first->id], $page->viewData('demands')->pluck('id')->all());
        $this->assertSame(1, (int) $page->viewData('totals')['du_kien']->demands);
        $this->assertSame(10, (int) $page->viewData('totals')['huy']->people);
    }

    public function test_detail_shows_history_and_only_allowed_actions(): void
    {
        $show    = fn (RecruitmentDemand $d) => $this->get(route('backend.recruitment-demands.show', $d))->assertOk();
        $this->as('org_manager')->add();
        $this->add(1);
        [$a, $b] = $this->rows();
        $this->put($this->link('update', $a), ['quantity' => 12, 'salary_min' => 9000000])->assertRedirect($this->link('show', $a));
        $show($a)->assertSee('số người từ 10 thành 12, lương thấp nhất')->assertSee('Chưa ghi:')->assertSee($this->link('edit', $a), false)
            ->assertDontSee($this->link('reopen', $a), false)->assertDontSee('btn-success', false);

        // Người thẩm định: xác nhận tại trang, sang dòng chờ kế tiếp, không sửa.
        $this->as('labor_department');
        $show($a)->assertSee('btn-success', false)->assertSee($this->link('show', $b), false)->assertDontSee($this->link('edit', $a), false);
        $this->get($this->link('edit', $a))->assertForbidden();
        $this->post(route('backend.recruitment-demands.confirm'), ['ids' => [$a->id]])->assertSessionHasNoErrors();
        $show($a)->assertSee($this->link('reopen', $a), false)->assertDontSee('btn-success', false);
        $show($b)->assertDontSee('Xem dòng chờ tiếp theo');
        $this->as('org_manager');
        $show($a)->assertSee('Đặt hàng đào tạo')->assertDontSee($this->link('cancel', $a), false);

        // Kỳ sau có số để so sánh; tổ chức khác không mở được; kỳ đã gửi duyệt chỉ xem.
        $next = ReportingPeriod::create(['code' => 'TEST-B9', 'name' => 'T2', 'starts_on' => '2028-01-01', 'ends_on' => '2028-12-31']);
        $job  = JobCategory::where('code', '1211')->value('id') ?? JobCategory::where('level_depth', 4)->where('code', 'like', '1%')->value('id'); // nghề không có trong dữ liệu mẫu
        $this->add(0, ['job_category_id' => $job, 'quantity' => 12])->assertSessionHasNoErrors();
        $this->add(0, ['job_category_id' => $job, 'period_id' => $next->id, 'quantity' => 15]);
        $show(RecruitmentDemand::withoutTenant()->where('period_id', $next->id)->sole())->assertSee(': 12, tăng 3');
        $foreign = RecruitmentDemand::create([
            'organization_id' => Organization::where('is_system', true)->value('id'), 'period_id' => $this->period->id, 'quantity' => 1, 'ward_code' => $this->wards[2],
            'job_category_id' => JobCategory::where('code', '2152')->value('id'), 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id'),
        ]);
        $this->get($this->link('show', $foreign))->assertNotFound();
        $this->get($this->link('edit', $foreign))->assertNotFound();
        $this->period->submit(User::where('email', 'business_admin@demo.test')->firstOrFail());
        $show($b)->assertDontSee($this->link('edit', $b), false)->assertDontSee($this->link('cancel', $b), false);
        $this->get($this->link('edit', $b))->assertRedirect($this->link('show', $b));
        $this->get(route('backend.recruitment-demands.create', ['period' => $this->period->id]))->assertOk()->assertSee('Kỳ này không nhận số liệu');
    }
}

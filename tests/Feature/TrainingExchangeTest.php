<?php

namespace Tests\Feature;

use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Models\Ward;
use App\Services\Dashboard\CollectionTodos;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use App\Support\Navigation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Đặt hàng đào tạo. Chạy trên DB dev, chỉ rollback bằng transaction. */
class TrainingExchangeTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private Organization $company;

    private Organization $school;

    private Organization $other;

    private User $buyer;

    private User $teacher;

    private User $rival;

    private User $reviewer;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period   = ReportingPeriod::create(['code' => 'TEST-KN', 'name' => 'T', 'starts_on' => '2099-01-01', 'ends_on' => '2099-12-31'])->refresh();
        $this->source   = DataSource::where('code', 'KHAO-SAT')->value('id');
        $this->reviewer = User::where('email', 'regulator@demo.test')->firstOrFail();
        $this->company  = Organization::where('slug', 'demo')->firstOrFail();
        [$this->school, $this->other] = array_map(fn ($n) => Organization::create(['name' => "Trường thử {$n}", 'slug' => "test-truong-{$n}", 'status' => 'active']), ['A', 'B']);
        $this->buyer    = $this->ready(User::where('email', 'org_manager@demo.test')->firstOrFail());
        $this->teacher  = $this->member($this->school, 'training_center');
        $this->rival    = $this->member($this->other, 'training_center');
    }

    private function ready(User $user): User
    {
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    private function member(Organization $org, string ...$roles): User
    {
        $user = User::create(['name' => 'T', 'email' => uniqid('t') . '@example.test', 'password' => 'x', 'organization_id' => $org->id, 'email_verified_at' => now()]);
        setPermissionsTeamId($org->id);
        $user->assignRole($roles);
        setPermissionsTeamId(null);

        return $this->ready($user->fresh());
    }

    private function as(User $user): static
    {
        TenantContext::flush();
        $this->app['auth']->forgetGuards();

        return $this->actingAs($user->fresh());
    }

    private function demand(int $quantity, string $job = '7421', ?Organization $org = null, bool $confirmed = true, int $ward = 0): RecruitmentDemand
    {
        $demand = RecruitmentDemand::create(['organization_id' => ($org ?? $this->company)->id, 'period_id' => $this->period->id, 'job_category_id' => JobCategory::where('code', $job)->value('id'),
            'ward_code' => Ward::where('province_code', '25')->where('is_active', true)->orderBy('ward_code')->skip($ward)->value('ward_code'), 'quantity' => $quantity, 'data_source_id' => $this->source]);
        $confirmed && $demand->confirm($this->reviewer);

        return $demand;
    }

    private function offering(string $job = '7421', ?Organization $org = null, bool $confirmed = true): TrainingOffering
    {
        $row = TrainingOffering::create(['organization_id' => ($org ?? $this->school)->id, 'period_id' => $this->period->id, 'job_category_id' => JobCategory::where('code', $job)->value('id'),
            'academic_major_id' => AcademicMajor::where('code', $job === '7421' ? '520225' : '480201')->where('education_level', 'college')->value('id'), 'enrollment_quota' => 50, 'data_source_id' => $this->source]);
        $confirmed && $row->confirm($this->reviewer);

        return $row;
    }

    private function seekers(int $count, string $job = '7421'): void
    {
        foreach (range(1, $count) as $i) {
            $person = Person::create(['full_name' => 'T']);
            Consent::grant($person, $this->company, \App\Enums\ConsentPurpose::LaborStatistics, [\App\Enums\DataCategory::NationalId, \App\Enums\DataCategory::LaborProfile], 'v1', 'P');
            PersonIdentifier::register($person, sprintf('99995555%04d', $i));
            $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'employment_status' => 'unemployed', 'job_category_id' => JobCategory::where('code', $job)->value('id')]));
        }
    }

    private function place(RecruitmentDemand $demand, TrainingOffering $offering, int $quantity, array $more = [])
    {
        return $this->as($this->buyer)->post(route('backend.training-orders.store'), ['demand_id' => $demand->id, 'offering_id' => $offering->id, 'quantity' => $quantity, ...$more]);
    }

    private function order(string $action, TrainingOrder $order, User $user, array $data = [])
    {
        return $this->as($user)->post(route("backend.training-orders.{$action}", $order), $data);
    }

    private function lastOrder(): TrainingOrder
    {
        return TrainingOrder::where('period_id', $this->period->id)->orderByDesc('created_at')->orderByDesc('id')->firstOrFail();
    }

    public function test_order_is_limited_by_own_demand_and_province_shortage(): void
    {
        $demand   = $this->demand(20);
        $offering = $this->offering();
        $this->seekers(8); // toàn tỉnh thiếu 20 - 8 = 12

        $this->place($demand, $offering, 13)->assertSessionHasErrors();
        $this->place($demand, $offering, 0)->assertSessionHasErrors('quantity');
        $this->place($demand, $offering, 5, ['needed_by' => today()->subDay()->format('Y-m-d')])->assertSessionHasErrors('needed_by');
        $this->assertSame(0, TrainingOrder::where('period_id', $this->period->id)->count());

        $this->place($demand, $offering, 9)->assertSessionHasNoErrors();
        $order = $this->lastOrder();
        $this->assertSame([$this->company->id, $this->school->id, 9, 'cho_duyet', $this->buyer->id], [$order->organization_id, $order->provider_id, $order->quantity, $order->status->value, $order->sent_by]);
        $this->place($demand, $offering, 4)->assertSessionHasErrors();          // chỉ còn thiếu 3
        $page = $this->get(route('backend.training-orders.index', ['period' => $this->period->id, 'demand' => $demand->id]))->assertOk()->assertSee('Trường thử A')->assertSee('max="3"', false);
        $this->assertSame([7421 => 3], $page->viewData('shortages'));
        $this->place($demand, $offering, 3)->assertSessionHasNoErrors();
        $this->place($demand, $offering, 1)->assertSessionHasErrors();

        // Đơn bị từ chối hoặc hủy thì trả lại phần đã đặt.
        $this->order('reject', $order, $this->teacher, ['note' => 'Hết chỗ'])->assertSessionHasNoErrors();
        $this->place($demand, $offering, 9)->assertSessionHasNoErrors();
        $this->order('cancel', $this->lastOrder()->fresh(), $this->buyer)->assertSessionHasNoErrors();

        // Phần nhu cầu riêng cũng là giới hạn, dù toàn tỉnh thiếu nhiều hơn.
        $this->demand(50, org: $this->other);
        $this->place($demand, $offering, 18)->assertSessionHasErrors();
        $this->place($demand, $offering, 17)->assertSessionHasNoErrors();
    }

    public function test_order_needs_confirmed_demand_and_matching_confirmed_offering(): void
    {
        $good = $this->offering();
        $this->place($this->demand(9, confirmed: false), $good, 1)->assertNotFound();
        $this->place($this->demand(9, org: $this->other), $good, 1)->assertNotFound(); // nhu cầu của tổ chức khác
        $demand = $this->demand(9, ward: 1);
        $this->place($demand, $this->offering('7421', $this->other, false), 1)->assertSessionHasErrors();
        $this->place($demand, $this->offering('2511'), 1)->assertSessionHasErrors();
        $this->place($demand, $this->offering('7421', $this->company), 1)->assertSessionHasErrors(); // chính mình
        $this->place($demand, $good, 1)->assertSessionHasNoErrors();

        $this->as($this->teacher)->post(route('backend.training-orders.store'), [])->assertForbidden();
    }

    public function test_surplus_blocks_orders_and_hidden_numbers_stay_hidden(): void
    {
        $this->seekers(9);
        $demand   = $this->demand(6);
        $offering = $this->offering();
        $this->place($demand, $offering, 1)->assertSessionHasErrors(); // 9 người tìm, cần 6

        LaborProfile::where('period_id', $this->period->id)->limit(6)->get()->each->delete(); // còn 3 người: bị ẩn
        $page = $this->as($this->buyer)->get(route('backend.training-orders.index', ['period' => $this->period->id]))->assertOk()->assertSee('Không công bố');
        $this->assertSame([7421 => null], $page->viewData('shortages'));
        $this->place($demand, $offering, 7)->assertSessionHasErrors();
        $this->place($demand, $offering, 6)->assertSessionHasNoErrors();
    }

    public function test_order_flow_and_who_may_do_what(): void
    {
        $demand = $this->demand(20);
        $this->place($demand, $this->offering(), 10, ['note' => 'Ca tối'])->assertSessionHasNoErrors();
        $order = $this->lastOrder();
        $url   = route('backend.training-orders.index', ['period' => $this->period->id]);

        $this->order('accept', $order, $this->buyer)->assertForbidden();
        $this->order('accept', $order, $this->rival)->assertNotFound();
        $this->order('cancel', $order, $this->rival)->assertNotFound();
        $this->order('cancel', $order, $this->teacher)->assertForbidden(); // chưa nhận thì bên nhận chỉ từ chối
        $this->as($this->rival)->get($url)->assertOk()->assertDontSee('Ca tối');
        $this->as($this->teacher)->get($url)->assertOk()->assertSee('Ca tối')->assertDontSee('Nhu cầu có thể đặt hàng');
        $this->order('reject', $order, $this->teacher)->assertSessionHasErrors('note');
        $this->order('complete', $order, $this->teacher, ['trained_quantity' => 5])->assertSessionHasErrors();

        // Nhu cầu bị mở lại hoặc giảm sau khi gửi: không nhận được.
        $demand->fresh()->reopen();
        $this->order('accept', $order, $this->teacher)->assertSessionHasErrors();
        $demand = RecruitmentDemand::withoutTenant()->find($demand->id);
        $demand->update(['quantity' => 9]);
        $demand->confirm($this->reviewer);
        $this->order('accept', $order, $this->teacher)->assertSessionHasErrors();
        $demand->reopen();
        $demand->update(['quantity' => 10]);
        $demand->confirm($this->reviewer);
        $this->order('accept', $order, $this->teacher, ['note' => 'Đồng ý'])->assertSessionHasNoErrors();
        $this->order('accept', $order, $this->teacher)->assertSessionHasErrors();

        $this->order('cancel', $order, $this->buyer)->assertSessionHasErrors(); // đã nhận thì phải nêu lý do
        $this->order('complete', $order, $this->teacher, ['trained_quantity' => 11])->assertSessionHasErrors();
        $this->order('complete', $order, $this->buyer, ['trained_quantity' => 8])->assertForbidden();
        $this->order('complete', $order, $this->teacher, ['trained_quantity' => 8])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(['hoan_thanh', 8, $this->teacher->id], [$order->status->value, $order->trained_quantity, $order->responded_by]);
        $this->order('cancel', $order, $this->buyer, ['note' => 'x'])->assertForbidden();
    }

    public function test_sender_can_never_answer_even_as_super_admin(): void
    {
        $this->place($demand = $this->demand(20), $offering = $this->offering(), 5);
        $order = $this->lastOrder();
        $admin = $this->ready(User::where('email', 'super-admin@system.local')->firstOrFail());
        $this->as($admin)->post(route('backend.training-orders.store'), ['demand_id' => $demand->id, 'offering_id' => $offering->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $mine = TrainingOrder::where('sent_by', $admin->id)->where('period_id', $this->period->id)->sole();
        $this->order('accept', $mine, $admin)->assertSessionHasErrors();
        $this->assertSame('cho_duyet', $mine->fresh()->status->value);
        $this->order('accept', $order, $admin)->assertSessionHasNoErrors();

        foreach ([['responded_by' => $admin->id], ['provider_id' => $this->company->id]] as $bad) {
            try {
                DB::table('training_orders')->where('id', $mine->id)->update($bad);
                $this->fail('CSDL phải chặn');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(\DomainException::class);
        $mine->fresh()->update(['quantity' => 99]);
    }

    public function test_progress_board_follows_orders_and_hides_small_groups(): void
    {
        $rows = fn () => collect(app(\App\Services\TrainingOrderProgress::class)->forPeriod($this->period->fresh())['rows'])->keyBy('key')
            ->map(fn ($r) => [$r['shortage'], $r['ordered'], $r['taken'], $r['trained'], $r['remaining'], $r['state']])->all();
        $this->assertSame([], $rows());
        $demand   = $this->demand(20);
        $offering = $this->offering();
        $this->seekers(8);
        $this->assertSame([7421 => [12, 0, 0, 0, 12, 'unordered']], $rows());

        $this->place($demand, $offering, 10);
        $first = $this->lastOrder();
        $this->assertSame([7421 => [12, 10, 0, 0, 12, 'waiting']], $rows());
        $this->order('accept', $first, $this->teacher);
        $this->assertSame([7421 => [12, 10, 10, 0, 12, 'running']], $rows());
        $this->order('complete', $first, $this->teacher, ['trained_quantity' => 3]);
        $this->assertSame([7421 => [12, 10, 10, 3, 9, 'finished']], $rows());

        // 7 người chưa dạy được thì đặt lại được: 12 - 3 = 9.
        $this->place($demand, $offering, 10)->assertSessionHasErrors();
        $this->place($demand, $offering, 9)->assertSessionHasNoErrors();
        $second = TrainingOrder::where('period_id', $this->period->id)->where('status', 'cho_duyet')->sole();
        $this->assertSame([7421 => [12, 19, 10, 3, 9, 'waiting']], $rows());
        $this->order('accept', $second, $this->teacher);
        $this->order('complete', $second, $this->teacher, ['trained_quantity' => 9]);
        $this->assertSame([7421 => [12, 19, 19, 12, 0, 'enough']], $rows());

    }

    public function test_progress_board_masks_small_groups_and_is_for_the_department_only(): void
    {
        $this->seekers(3); // dưới ngưỡng công bố
        $this->place($this->demand(9), $this->offering(), 4)->assertSessionHasNoErrors();
        $board = fn () => app(\App\Services\TrainingOrderProgress::class)->forPeriod($this->period->fresh());
        $row   = $board()['rows'][0];
        $this->assertSame([null, 4, null, 'waiting'], [$row['shortage'], $row['ordered'], $row['remaining'], $row['state']]);
        $this->order('reject', $this->lastOrder(), $this->teacher, ['note' => 'Hết chỗ']);
        $row = $board()['rows'][0];
        $this->assertSame([null, 0, 'unordered'], [$row['shortage'], $row['ordered'], $row['state']]);

        $url = route('backend.training-orders.index', ['period' => $this->period->id]);
        $this->as($this->member($this->company, 'labor_department'))->get($url)->assertOk()->assertSee('Theo dõi theo nghề, toàn tỉnh')->assertSee('Không công bố')->assertSee('1 nghề chưa có đơn');
        foreach ([$this->buyer, $this->teacher] as $user) {
            $this->as($user)->get($url)->assertOk()->assertDontSee('Theo dõi theo nghề, toàn tỉnh');
        }
    }

    public function test_visibility_menu_and_todos(): void
    {
        $this->place($this->demand(9), $this->offering(), 3, ['note' => 'Đơn thử hiển thị']);
        $orders = route('backend.training-orders.index', ['period' => $this->period->id]);

        $department = $this->member($this->company, 'labor_department');
        $this->as($department)->get($orders)->assertOk()->assertSee('Đơn thử hiển thị')->assertDontSee('>Nhận<', false);

        foreach (['individual', 'regulator'] as $role) {
            $this->as($this->ready(User::where('email', "{$role}@demo.test")->firstOrFail()))->get($orders)->assertForbidden();
        }

        $menu = function (User $user) {
            $this->as($user)->get(route('backend.dashboard'))->assertOk();

            return json_encode(array_values(Navigation::groups(auth()->user())), JSON_UNESCAPED_UNICODE);
        };
        $todos = fn () => implode('|', array_column(app(CollectionTodos::class)->for(auth()->user()), 'title'));
        $this->assertStringContainsString('Đặt hàng đào tạo', $menu($this->teacher));
        $this->assertStringContainsString('1 đơn đặt hàng đào tạo chờ trả lời', $todos());
        $own = $menu($this->buyer);
        $this->assertStringContainsString('Đặt hàng đào tạo', $own);
        $this->assertStringNotContainsString('Chia sẻ thiết bị', $own);
        $this->assertStringNotContainsString('Bản sao số', $own);
        $this->assertStringNotContainsString('chờ trả lời', $todos());
    }

    public function test_sample_command_loads_and_removes_cleanly(): void
    {
        $this->artisan('sample:training-exchange --remove')->assertSuccessful();
        $count = fn () => array_map(fn ($t) => DB::table($t)->count(), ['organizations', 'users', 'model_has_roles', 'training_orders', 'training_offerings', 'training_equipment']);
        $before = [$count(), DB::table('recruitment_demands')->where('status', 'da_xac_nhan')->count()];
        $this->artisan('sample:pilot-positions')->assertSuccessful();
        $this->artisan('sample:training-exchange')->assertSuccessful();
        $loaded = $count();
        $this->artisan('sample:training-exchange')->assertSuccessful();
        $this->assertSame($loaded, $count());
        $this->artisan('sample:pilot-positions --remove')->assertFailed(); // nhu cầu đang làm căn cứ cho đơn

        $order = TrainingOrder::whereHas('provider', fn ($q) => $q->where('slug', 'like', 'mau-dao-tao-%'))->firstOrFail();
        DB::table('training_orders')->where('id', $order->id)->update(['note' => 'Người dùng tự nhập']);
        $this->artisan('sample:training-exchange --remove')->assertFailed();
        $this->assertSame($loaded, $count());
        DB::table('training_orders')->where('id', $order->id)->update(['note' => $order->note]);
        $this->artisan('sample:training-exchange --remove')->assertSuccessful();
        $this->assertSame($before, [$count(), DB::table('recruitment_demands')->where('status', 'da_xac_nhan')->count()]);

        $this->app['env'] = 'production';
        $this->artisan('sample:training-exchange')->assertFailed();
        $this->app['env'] = 'testing';
    }
}

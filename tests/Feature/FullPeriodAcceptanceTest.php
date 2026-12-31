<?php

namespace Tests\Feature;

use App\Enums\DataCategory;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\ReportingPeriodSnapshot;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\TrainingOrder;
use App\Models\User;
use App\Models\Ward;
use App\Services\CollectionProgress;
use App\Services\PeriodChecklist;
use App\Services\SupplyDemandReport;
use App\Services\TrainingOrderProgress;
use App\Shared\Tenancy\Models\Organization;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/**
 * Nghiệm thu trọn một kỳ: lập kỳ → đồng ý → cung → cầu → đào tạo → đối chiếu → gửi, trả lại, gửi lại, chốt → đặt hàng → kết quả.
 * Mọi thao tác đi qua HTTP bằng đúng tài khoản của từng bên; số mong đợi được tính tay, không lấy từ code.
 */
class FullPeriodAcceptanceTest extends TestCase
{
    use DatabaseTransactions;

    private array $orgs;

    private array $users;

    private array $wards;

    private ReportingPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->wards = Ward::where('province_code', '25')->where('is_active', true)->orderBy('ward_code')->limit(2)->pluck('ward_code')->all();
        foreach (['tinh' => null, 'dn' => '9990000011', 'truong' => '9990000022'] as $key => $tax) {
            $this->orgs[$key] = Organization::create(['name' => "NT {$key}", 'slug' => "test-nt-{$key}", 'status' => 'active']);
            $this->orgs[$key]->forceFill(['tax_code' => $tax])->save();
        }
        foreach (['admin' => ['tinh', 'business_admin'], 'xa' => ['tinh', 'ward_officer'], 'duyet' => ['tinh', 'regulator'], 'so' => ['tinh', 'labor_department'],
            'dn' => ['dn', 'org_manager'], 'truong' => ['truong', 'training_center']] as $key => [$org, $role]) {
            $user = User::create(['name' => "NT {$key}", 'email' => "nt-{$key}@example.test", 'password' => 'x', 'organization_id' => $this->orgs[$org]->id, 'email_verified_at' => now()]);
            $user->forceFill(['two_factor_confirmed_at' => now()])->save();
            setPermissionsTeamId($this->orgs[$org]->id);
            $user->assignRole($role);
            $this->users[$key] = $user;
        }
        setPermissionsTeamId(null);
        $this->users['xa']->wards()->sync([$this->wards[0]]);
    }

    private function as(string $who): static
    {
        TenantContext::flush();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        return $this->actingAs($this->users[$who]->fresh());
    }

    private function send(string $who, string $route, mixed $params = [], array $data = [], string $method = 'post'): TestResponse
    {
        return $this->as($who)->{$method}(route("backend.{$route}", $params), $data);
    }

    private function ok(TestResponse $response): TestResponse
    {
        return $response->assertSessionHasNoErrors()->assertRedirect();
    }

    private function refused(TestResponse $response): TestResponse
    {
        return $response->assertRedirect()->assertSessionHasErrors();
    }

    private function job(string $code): string
    {
        return JobCategory::where('code', $code)->value('id');
    }

    private function consent(string $id, array $categories = [DataCategory::NationalId, DataCategory::LaborProfile]): TestResponse
    {
        return $this->send('xa', 'paper-consents.store', [], ['full_name' => "Người {$id}", 'national_id' => $id, 'proof_reference' => "NT-{$id}", 'signed_on' => today()->format('Y-m-d'),
            'categories' => array_column($categories, 'value')]);
    }

    private function upload(string $who, string $type, string $csv): TestResponse
    {
        $preview = $this->ok($this->send($who, "data-imports.{$type}.store", [], ['period_id' => $this->period->id, 'cutoff_date' => today()->format('Y-m-d'), 'file' => UploadedFile::fake()->createWithContent('a.csv', $csv)]))->headers->get('Location');
        $this->get($preview)->assertOk();

        return $this->ok($this->post($preview . '/commit'));
    }

    private function demand(string $job): RecruitmentDemand
    {
        return RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->where('job_category_id', $this->job($job))->sole();
    }

    private function profile(array $extra): array
    {
        return ['period_id' => $this->period->id, 'birth_year' => 1995, 'employment_status' => 'unemployed', 'job_category_id' => $this->job('7421'), 'ward_code' => $this->wards[0], 'qualification_level' => 'untrained', ...$extra];
    }

    private function collect(): void
    {
        // 1. Lập kỳ
        $form = ['code' => 'NT-2090', 'name' => 'Kỳ nghiệm thu', 'starts_on' => '2090-01-01', 'ends_on' => '2090-12-31'];
        $this->send('duyet', 'reporting-periods.store', [], $form)->assertForbidden();
        $this->ok($this->send('admin', 'reporting-periods.store', [], $form));
        $this->refused($this->send('admin', 'reporting-periods.store', [], $form));
        $this->period = ReportingPeriod::where('code', 'NT-2090')->sole();

        // 2. Đồng ý, 3. Cung
        $first = '999977770001';
        $this->refused($this->send('xa', 'labor-profiles.store', [], $this->profile(['national_id' => $first])));   // chưa có đồng ý
        $this->refused($this->consent('025190000001'));                                                               // số thật bị rào chặn
        $this->ok($this->consent($first));
        $this->refused($this->send('xa', 'labor-profiles.store', [], $this->profile(['national_id' => $first, 'ward_code' => $this->wards[1]])));
        $this->ok($this->send('xa', 'labor-profiles.store', [], $this->profile(['national_id' => $first])));
        $this->refused($this->send('xa', 'labor-profiles.store', [], $this->profile(['national_id' => $first])));   // trùng người
        $csv = "national_id,birth_year,employment_status,formality,is_grassroots_official,is_disabled,job_category_code,ward_code\n";
        foreach (range(2, 22) as $i) {
            $id = sprintf('99997777%04d', $i);
            $i === 22 || $this->ok($this->consent($id));
            // 2–8: tìm việc 7421; 9–14: tìm việc 2511; 15–21: đang làm 7421; 22: chưa đồng ý nên bị loại.
            $csv .= "{$id},1990," . ($i <= 14 ? 'unemployed,' : 'employed,formal') . ',0,,' . ($i >= 9 && $i <= 14 ? '2511' : '7421') . ",{$this->wards[0]}\n";
        }
        $this->upload('xa', 'labor', $csv);
        $this->assertSame(21, LaborProfile::where('period_id', $this->period->id)->count());

        // 4. Cầu: một dòng nhập tay, một dòng nạp file, có một dòng của mã số thuế khác bị loại
        $this->ok($this->send('dn', 'recruitment-demands.store', [], ['period_id' => $this->period->id, 'job_category_id' => $this->job('7421'), 'ward_code' => $this->wards[1], 'quantity' => 20]));
        $this->upload('dn', 'demands', "tax_code,job_category_code,ward_code,quantity\n9990000011,2511,{$this->wards[0]},4\n9990000022,2511,{$this->wards[0]},99\n");
        $this->assertSame(24, (int) RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->sum('quantity'));
        $ids = [$this->demand('7421')->id, $this->demand('2511')->id];
        $this->send('dn', 'recruitment-demands.confirm', [], ['ids' => $ids])->assertForbidden();
        $this->send('admin', 'recruitment-demands.confirm', [], ['ids' => $ids])->assertForbidden();
        $this->ok($this->send('so', 'recruitment-demands.confirm', [], ['ids' => [$ids[0]]]));

        // 5. Đào tạo
        $major = AcademicMajor::where('code', '520225')->where('education_level', 'college')->value('id');
        $this->ok($this->send('truong', 'training-data.store', 'offerings', ['period_id' => $this->period->id, 'academic_major_id' => $major, 'job_category_id' => $this->job('7421'), 'enrollment_quota' => 30, 'graduates' => 10]));
        $this->upload('truong', 'equipment', "tax_code,name,quantity,usable_quantity,education_level,major_code\n9990000022,Máy nghiệm thu,5,4,college,520225\n");
        $offering = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->sole();
        $machine  = TrainingEquipment::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->send('truong', 'training-data.confirm', 'offerings', ['ids' => [$offering->id]])->assertForbidden();
        $this->ok($this->send('so', 'training-data.confirm', 'offerings', ['ids' => [$offering->id]]));
        $this->ok($this->send('so', 'training-data.confirm', 'equipment', ['ids' => [$machine->id]]));
        $this->refused($this->send('truong', 'training-data.update', ['offerings', $offering->id], ['enrollment_quota' => 999], 'put')); // đã xác nhận thì không tự sửa
        $this->confirmAll($this->period->id);
    }

    private function lock(): void
    {
        $this->ok($this->send('so', 'recruitment-demands.confirm', [], ['ids' => [$this->demand('2511')->id]]));
        $this->ok($this->send('admin', 'reporting-periods.submit', $this->period));
        $this->ok($this->send('duyet', 'reporting-periods.approve', $this->period));
    }

    /** Số tính tay: 8 người tìm việc 7421, 6 người tìm việc 2511, 7 người đang làm; cần 20 và 4. */
    private function assertNumbers(array $report): void
    {
        $this->assertSame([21, 7, 14, 24], [$report['total'], $report['status']['employed'], $report['status']['unemployed'], $report['demand']]);
        $this->assertSame(66.7, $report['rate']);
        $this->assertSame([[7421, 8, 20, 12], [2511, 6, 4, -2]], array_map(fn ($r) => [(int) $r['key'], $r['unemployed'], $r['demand'], $r['gap']], $report['matches']));
        $training = collect($report['training_jobs'])->firstWhere('key', '74');
        $this->assertSame([20, 30, 10], [$training['confirmed'], $training['quota'], $training['graduates']]);
    }

    public function test_collect_reconcile_return_and_lock(): void
    {
        $this->collect();

        // 6. Đối chiếu
        $this->assertNumbers(app(SupplyDemandReport::class)->forPeriod($this->period, null));
        $warnings = fn () => array_merge(...array_column(app(PeriodChecklist::class)->for($this->period->fresh()), 'warnings'));
        $this->assertSame(['1/2 nhu cầu chưa xác nhận'], $warnings());
        $this->assertSame('pending', app(CollectionProgress::class)->demands($this->period)->firstWhere('name', 'NT dn')['state']);
        foreach (['so', 'duyet', 'admin'] as $who) {
            $this->as($who)->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk();
        }
        $this->as('dn')->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertForbidden();
        $this->as('dn')->get(route('backend.labor-profiles.index'))->assertForbidden();

        // 7. Gửi duyệt: không ai sửa được số liệu
        $this->send('dn', 'reporting-periods.submit', $this->period)->assertForbidden();
        $this->refused($this->send('duyet', 'reporting-periods.approve', $this->period)); // chưa gửi
        $this->ok($this->send('admin', 'reporting-periods.submit', $this->period));
        $this->assertFrozen();
        $this->send('admin', 'reporting-periods.approve', $this->period)->assertForbidden();
        $this->refused($this->send('duyet', 'reporting-periods.return', $this->period, ['reason' => 'x']));
        $this->ok($this->send('duyet', 'reporting-periods.return', $this->period, ['reason' => 'Còn nhu cầu chưa xác nhận']));

        // Người gửi đọc được lý do ở trang kỳ và được nhắc ở Dashboard; gửi lại thì lời nhắc hết
        $told = fn () => [str_contains($this->as('admin')->get(route('backend.reporting-periods.index'))->assertOk()->content(), 'Còn nhu cầu chưa xác nhận'),
            in_array('Kỳ bị trả lại: Còn nhu cầu chưa xác nhận', array_column($this->get(route('backend.dashboard'))->viewData('action_feed'), 'title'), true)];
        $this->assertSame([true, true], $told());

        // Sửa theo yêu cầu rồi gửi lại
        $this->ok($this->send('so', 'recruitment-demands.confirm', [], ['ids' => [$this->demand('2511')->id]]));
        $this->assertSame([], $warnings());
        $this->ok($this->send('admin', 'reporting-periods.submit', $this->period));
        $this->assertSame([false, false], $told());
        $this->ok($this->send('duyet', 'reporting-periods.approve', $this->period));
        $this->assertFrozen();
        $this->refused($this->send('duyet', 'reporting-periods.return', $this->period, ['reason' => 'Mở lại kỳ đã chốt']));

        // Số đã chốt khớp số tính tay và không đổi khi có người rút đồng ý
        $this->assertTrue(ReportingPeriodSnapshot::where('period_id', $this->period->id)->whereNull('organization_id')->exists());
        $frozen = fn () => app(SupplyDemandReport::class)->forPeriod($this->period->fresh(), null);
        $this->assertNumbers($frozen());
        $before  = $frozen();
        $consent = Consent::where('proof_reference', 'NT-999977770001')->sole();
        $this->ok($this->send('xa', 'paper-consents.withdraw', $consent, ['reference' => 'RUT-1']));
        $this->assertSame($before, $frozen());
        $profile = LaborProfile::where('person_id', $consent->person_id)->where('period_id', $this->period->id)->sole();
        $this->as('xa')->get(route('backend.labor-profiles.show', $profile))->assertNotFound();

        // Nhật ký ghi đủ bốn lần chuyển trạng thái, đúng người
        $log = DB::table('activity_log')->where('subject_id', $this->period->id)->where('action', 'like', 'reporting_period.%')->orderBy('created_at')->orderBy('id')->pluck('action')->all();
        $this->assertEqualsCanonicalizing(['reporting_period.cho_duyet', 'reporting_period.nhap', 'reporting_period.cho_duyet', 'reporting_period.da_chot'], array_values($log));
    }

    private function assertFrozen(): void
    {
        $count  = fn () => [LaborProfile::where('period_id', $this->period->id)->count(), (int) RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->sum('quantity'),
            TrainingEquipment::withoutTenant()->where('period_id', $this->period->id)->count()];
        $before = $count();
        $this->ok($this->consent($extra = '999977770099'));
        $this->refused($this->send('xa', 'labor-profiles.store', [], $this->profile(['national_id' => $extra])));
        $this->refused($this->send('dn', 'recruitment-demands.store', [], ['period_id' => $this->period->id, 'job_category_id' => $this->job('2512'), 'ward_code' => $this->wards[1], 'quantity' => 5]));
        $this->refused($this->send('dn', 'recruitment-demands.update', $this->demand('2511'), ['quantity' => 50], 'put'));
        $this->refused($this->send('so', 'recruitment-demands.reopen', $this->demand('7421')));
        $this->refused($this->send('truong', 'training-data.store', 'equipment', ['period_id' => $this->period->id, 'name' => 'Máy mới', 'quantity' => 1]));
        $this->refused($this->send('dn', 'data-imports.demands.store', [], ['period_id' => $this->period->id, 'cutoff_date' => today()->format('Y-m-d'), 'file' => UploadedFile::fake()->createWithContent('a.csv', "tax_code,job_category_code,ward_code,quantity\n9990000011,2512,{$this->wards[0]},4\n")]));
        $this->assertSame($before, $count());
    }

    public function test_orders_after_lock_reach_the_department_board(): void
    {
        $this->collect();
        $this->lock();
        $offering = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->sole();
        $place    = fn (int $n) => $this->send('dn', 'training-orders.store', [], ['demand_id' => $this->demand('7421')->id, 'offering_id' => $offering->id, 'quantity' => $n]);
        $board    = fn () => array_map(fn ($r) => array_values(array_diff_key($r, ['name' => 1])), app(TrainingOrderProgress::class)->forPeriod($this->period->fresh())['rows']);
        $this->assertSame([['7421', 12, 0, 0, 0, 12, 'unordered']], $board()); // 2511 thừa người nên không lên bảng

        $this->refused($place(13));
        $this->ok($place(12));
        $order = TrainingOrder::where('period_id', $this->period->id)->sole();
        $feed  = $this->as('truong')->get(route('backend.dashboard'))->assertOk()->viewData('action_feed');
        $todo  = collect($feed)->firstWhere('title', '1 đơn đặt hàng đào tạo chờ trả lời');
        $this->get($todo['link'])->assertOk()->assertSee('>Nhận<', false);
        $this->ok($this->send('truong', 'training-orders.accept', $order));
        $this->ok($this->send('truong', 'training-orders.complete', $order, ['trained_quantity' => 9]));
        $this->assertSame([['7421', 12, 12, 12, 9, 3, 'finished']], $board());
        $this->as('so')->get(route('backend.training-orders.index', ['period' => $this->period->id]))->assertOk()->assertSee('Đã dạy xong các đơn');
        $this->ok($place(3));
        $this->refused($place(1));
    }

    /** Trang mở từ menu không chọn kỳ: phải mở đúng kỳ đang có việc, kể cả khi đã lập kỳ mới. */
    public function test_open_orders_stay_reachable_after_the_next_period_is_created(): void
    {
        $this->collect();
        $this->lock();
        $offering = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->ok($this->send('dn', 'training-orders.store', [], ['demand_id' => $this->demand('7421')->id, 'offering_id' => $offering->id, 'quantity' => 5]));
        $this->ok($this->send('admin', 'reporting-periods.store', [], ['code' => 'NT-2091', 'name' => 'Kỳ sau', 'starts_on' => '2091-01-01', 'ends_on' => '2091-12-31']));
        foreach (['truong', 'dn', 'so'] as $who) {
            $page = $this->as($who)->get(route('backend.training-orders.index'))->assertOk();
            $this->assertSame('NT-2090', $page->viewData('period')->code, $who);
        }
    }

    /** Kỳ còn nháp: nhu cầu đang làm căn cứ cho đơn đã được cơ sở nhận thì không được rút. */
    public function test_demand_behind_an_open_order_cannot_be_pulled_away(): void
    {
        $this->collect();
        $offering = TrainingOffering::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->ok($this->send('dn', 'training-orders.store', [], ['demand_id' => $this->demand('7421')->id, 'offering_id' => $offering->id, 'quantity' => 10]));
        $order = TrainingOrder::where('period_id', $this->period->id)->sole();
        $this->ok($this->send('truong', 'training-orders.accept', $order));
        $this->send('dn', 'recruitment-demands.cancel', $this->demand('7421'))->assertForbidden(); // đã xác nhận thì doanh nghiệp không tự hủy
        $this->refused($this->send('so', 'recruitment-demands.reopen', $this->demand('7421')));
        $this->ok($this->send('dn', 'training-orders.cancel', $order, ['note' => 'Đổi kế hoạch']));
        $this->ok($this->send('so', 'recruitment-demands.reopen', $this->demand('7421')));
        $this->ok($this->send('dn', 'recruitment-demands.cancel', $this->demand('7421')));
    }
}

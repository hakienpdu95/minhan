<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\IndustrialZone;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Services\CollectionProgress;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;
use Tests\TestCase;

/** Tiến độ nộp số liệu và việc cần làm. Chạy trên DB dev, chỉ rollback bằng transaction. */
class CollectionProgressTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    private Organization $org;

    private array $wards;

    protected function setUp(): void
    {
        parent::setUp();
        // Ngày xa để là kỳ nháp mới nhất.
        $this->period = ReportingPeriod::create(['code' => 'TEST-TD', 'name' => 'T', 'starts_on' => '2095-01-01', 'ends_on' => '2095-12-31'])->refresh();
        $this->org    = Organization::create(['name' => 'Tổ chức thử tiến độ', 'slug' => 'test-tien-do']);
        $this->wards  = Ward::where('province_code', '25')->where('is_active', true)->orderBy('name')->limit(2)->get()->all();
    }

    private function user(string $role, ?Organization $org = null): User
    {
        $org ??= $this->org;
        $user  = User::create(['name' => "T {$role}", 'email' => uniqid() . '@example.test', 'password' => 'x', 'organization_id' => $org->id, 'email_verified_at' => now()]);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($org->id);
        $user->assignRole($role);

        return $user->fresh();
    }

    private function row(string $stream, string $name): ?array
    {
        return app(CollectionProgress::class)->{$stream}($this->period)->firstWhere('name', $name);
    }

    private function base(): array
    {
        return ['organization_id' => $this->org->id, 'period_id' => $this->period->id, 'data_source_id' => DataSource::where('code', 'KHAO-SAT')->value('id')];
    }

    private function demand(?User $by = null): RecruitmentDemand
    {
        return RecruitmentDemand::create([...$this->base(), 'job_category_id' => JobCategory::where('code', '2511')->value('id'), 'ward_code' => $this->wards[0]->ward_code, 'quantity' => 3, 'entered_by' => $by?->id]);
    }

    /** Việc của kỳ thử, theo đúng ngữ cảnh một lượt mở Dashboard. */
    private function todos(User $user): array
    {
        $feed = $this->actingAs($user)->get(route('backend.dashboard'))->assertOk()->viewData('action_feed');

        return array_values(array_column(array_filter($feed, fn ($item) => $item['subtitle'] === 'Kỳ TEST-TD'), 'title'));
    }

    public function test_ward_state_follows_live_consent_and_names_officers(): void
    {
        [$ward, $other] = $this->wards;
        $officer = $this->user('ward_officer');
        $officer->wards()->sync([$ward->ward_code]);
        $this->assertSame(['name' => $ward->name, 'detail' => 'T ward_officer', 'state' => 'missing'], $this->row('wards', $ward->name));
        $this->assertSame(148, app(CollectionProgress::class)->wards($this->period)->count());
        $this->assertSame(['1/1 xã bạn phụ trách chưa có hồ sơ lao động'], $this->todos($officer));

        $person  = Person::create(['full_name' => 'T']);
        $consent = Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
        PersonIdentifier::register($person, '999933330001');
        $this->confirmed(LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'ward_code' => $ward->ward_code]));
        $this->assertSame('done', $this->row('wards', $ward->name)['state']);
        $this->assertSame('missing', $this->row('wards', $other->name)['state']);
        $this->assertSame([], $this->todos($officer));

        $consent->withdraw();
        $this->assertSame('missing', $this->row('wards', $ward->name)['state']);
        DB::table('users')->where('id', $officer->id)->update(['status' => 'suspended']);
        $this->assertSame('Chưa gán cán bộ', $this->row('wards', $ward->name)['detail']);
        $officer->wards()->sync([]);
        DB::table('users')->where('id', $officer->id)->update(['status' => 'active']);
        $this->assertStringContainsString('chưa được gán xã', $this->todos($officer->fresh())[0]);
    }

    public function test_organizations_are_expected_by_entry_account(): void
    {
        $this->assertNull($this->row('demands', $this->org->name));
        $manager = $this->user('org_manager');
        $center  = $this->user('training_center');
        $this->assertSame(['name' => $this->org->name, 'detail' => 'Chưa khai nhu cầu', 'state' => 'missing'], $this->row('demands', $this->org->name));
        $this->assertSame('missing', $this->row('training', $this->org->name)['state']);
        $this->assertSame(['Tổ chức của bạn chưa khai nhu cầu tuyển dụng'], $this->todos($manager));
        $this->assertSame(['Tổ chức của bạn chưa khai ngành đang dạy', 'Tổ chức của bạn chưa khai thiết bị thực hành'], $this->todos($center));

        $demand   = $this->demand($manager);
        $offering = TrainingOffering::create([...$this->base(), 'academic_major_id' => AcademicMajor::where('major_level', 3)->where('is_active', true)->value('id'), 'entered_by' => $center->id]);
        $tool     = TrainingEquipment::create([...$this->base(), 'name' => 'Máy', 'quantity' => 1, 'entered_by' => $center->id]);
        $this->assertSame('1 nhu cầu, 1 chờ xác nhận', $this->row('demands', $this->org->name)['detail']);
        $this->assertSame([], [...$this->todos($manager), ...$this->todos($center)]);

        $sworn = $this->user('labor_department');
        $todos = $this->todos($sworn);
        $this->assertSame(['1 nhu cầu tuyển dụng chờ xác nhận', '1 ngành đang dạy chờ xác nhận', '1 dòng thiết bị chờ xác nhận'], array_slice($todos, 0, 3));
        $this->assertStringContainsString('148 xã', $todos[3]);

        $demand->confirm($sworn);
        $offering->confirm($sworn);
        $this->assertSame(['done', 'pending'], [$this->row('demands', $this->org->name)['state'], $this->row('training', $this->org->name)['state']]); // còn thiết bị
        $tool->confirm($sworn);
        $this->assertSame('1 ngành, đã xác nhận hết · 1 dòng thiết bị, đã xác nhận hết', $this->row('training', $this->org->name)['detail']);
        $this->assertCount(1, $this->todos($sworn));
        // Hủy hết thì coi như chưa nộp; khóa tài khoản và không có số liệu thì không còn trong danh sách.
        $demand->cancel();
        $this->assertSame('missing', $this->row('demands', $this->org->name)['state']);
        DB::table('users')->where('id', $manager->id)->update(['status' => 'suspended']);
        $this->assertNull($this->row('demands', $this->org->name));
    }

    public function test_confirmers_only_see_work_they_can_do(): void
    {
        $zone    = IndustrialZone::create(['code' => 'TD', 'name' => 'KCN TD', 'zone_type' => \App\Enums\IndustrialZoneType::cases()[0], 'province_code' => '25', 'legal_basis' => 'T']);
        $manager = $this->user('zone_manager');
        $demand  = $this->demand();
        $this->assertSame([], $this->todos($manager));
        $manager->industrialZones()->sync([$zone->id]);
        DB::table('organizations')->where('id', $this->org->id)->update(['industrial_zone_id' => $zone->id]);
        $this->assertSame(['1 nhu cầu tuyển dụng chờ xác nhận'], $this->todos($manager->fresh()));
        DB::table('recruitment_demands')->where('id', $demand->id)->update(['entered_by' => $manager->id]); // tự nhập thì không tự xác nhận được
        $this->assertSame([], $this->todos($manager->fresh()));

        $admin = $this->user('business_admin');
        $this->assertTrue(collect($this->todos($admin))->contains(fn ($t) => str_contains($t, 'cảnh báo cần xem trước khi gửi duyệt')));
        $this->period->submit($admin);
        $this->assertSame([], $this->todos($admin));
        $this->assertContains('Kỳ đang chờ duyệt, chốt', $this->todos($this->user('regulator')));
    }

    public function test_page_access_filters_and_links(): void
    {
        $url = fn (array $q = []) => route('backend.collection-progress.index', [...['period' => $this->period->id], ...$q]);
        $this->user('org_manager');
        foreach (['org_manager', 'training_center', 'ward_officer', 'zone_manager', 'individual', 'system_admin'] as $role) {
            $this->actingAs($this->user($role))->get($url())->assertForbidden();
        }
        foreach (['labor_department', 'business_admin', 'regulator'] as $role) {
            $this->actingAs($this->user($role))->get($url())->assertOk()->assertSee('0/148')->assertSee('không hiện số người');
        }
        $page = $this->get($url(['stream' => 'demands', 'state' => 'missing']))->assertOk()->assertSee($this->org->name);
        $this->assertSame(['missing'], collect($page->viewData('rows')->items())->pluck('state')->unique()->values()->all());
        $this->get($url(['stream' => 'demands', 'state' => 'done']))->assertDontSee($this->org->name);
        $this->assertCount(48, $this->get($url(['page' => 3]))->viewData('rows')->items());
        $this->get($url(['period' => '0198c0de-0000-7000-8000-000000000000']))->assertNotFound();
        $this->get($url(['stream' => 'x']))->assertSessionHasErrors('stream');
        $this->actingAs($this->user('business_admin'))->get(route('backend.reporting-periods.show', $this->period))->assertSee('chưa nộp');
    }
}

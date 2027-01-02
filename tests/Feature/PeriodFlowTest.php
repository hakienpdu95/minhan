<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\PeriodFlow;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Các trang thu thập dùng chung một kỳ và nối bước này sang bước kia. */
class PeriodFlowTest extends TestCase
{
    use DatabaseTransactions;

    private ReportingPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->period = ReportingPeriod::create(['code' => 'TEST-PF', 'name' => 'Kỳ nối bước', 'starts_on' => '2020-01-01', 'ends_on' => '2020-12-31'])->refresh();
    }

    private function user(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        setPermissionsTeamId($user->organization_id);

        return $user;
    }

    private function consent(string $number, ?string $organizationId = null, array $categories = [DataCategory::NationalId, DataCategory::LaborProfile]): Consent
    {
        $person  = Person::create(['full_name' => "Người {$number}"]);
        $consent = Consent::grant($person, Organization::findOrFail($organizationId ?? $this->user('business_admin')->organization_id), ConsentPurpose::LaborStatistics, $categories, 'v1', "P-{$number}");
        PersonIdentifier::register($person, $number);

        return $consent;
    }

    public function test_chosen_period_follows_the_user_across_pages(): void
    {
        $this->travelTo('2026-12-30'); // CSDL mẫu có kỳ 2027: sang năm 2027 kỳ đó mới là kỳ đang mở
        $this->actingAs($this->user('business_admin'));
        $viewing = fn (string $name) => $this->get(route("backend.{$name}.index"))->assertOk()->viewData('period')?->id;
        ReportingPeriod::create(['code' => 'TEST-SAU', 'name' => 'T', 'starts_on' => '2099-01-01', 'ends_on' => '2099-12-31']);
        $this->assertSame($this->period->id, $viewing('recruitment-demands')); // chưa chọn: kỳ đã bắt đầu, không phải kỳ lập sẵn
        $this->app['session']->flush();
        $this->actingAs($this->user('business_admin'));

        $this->get(route('backend.labor-profiles.index', ['period' => $this->period->id]))->assertOk();
        foreach (['paper-consents', 'labor-profiles', 'recruitment-demands', 'training-data', 'supply-demand', 'collection-progress'] as $name) {
            $this->assertSame($this->period->id, $viewing($name), $name);
        }
        $this->get(route('backend.supply-demand.index', ['period' => '0198c0de-0000-7000-8000-000000000000']))->assertNotFound();
        $this->assertSame($this->period->id, $viewing('supply-demand'));
    }

    public function test_profile_is_entered_straight_from_the_consent(): void
    {
        $this->actingAs($this->user('business_admin'));
        $consent = $this->consent('999966661001');
        $index   = route('backend.paper-consents.index', ['period' => $this->period->id, 'state' => 'waiting']);
        $create  = route('backend.labor-profiles.create', ['consent' => $consent->id, 'period' => $this->period->id]);
        $this->get($index)->assertOk()->assertSee('Người 999966661001')->assertSee(e($create), false);
        $this->get($create)->assertOk()->assertSee('Người 999966661001')->assertDontSee('name="national_id"', false);

        $this->post(route('backend.labor-profiles.store'), ['consent_id' => $consent->id, 'period_id' => $this->period->id, 'birth_year' => 1990])->assertSessionHasNoErrors();
        $profile = LaborProfile::where('person_id', $consent->person_id)->where('period_id', $this->period->id)->sole();
        $this->get($index)->assertDontSee('Người 999966661001');
        $this->get($create)->assertRedirect(route('backend.labor-profiles.show', $profile));
        $this->post(route('backend.labor-profiles.store'), ['period_id' => $this->period->id])->assertSessionHasErrors('national_id');
    }

    public function test_consent_shortcut_never_bypasses_scope(): void
    {
        $other   = Organization::where('is_system', true)->value('id');
        $foreign = $this->consent('999966661002', $other);
        $partial = $this->consent('999966661003', null, [DataCategory::NationalId]);
        $gone    = $this->consent('999966661004');
        $gone->withdraw();

        $this->actingAs($this->user('business_admin'));
        foreach ([$foreign, $partial, $gone] as $consent) {
            $this->get(route('backend.labor-profiles.create', ['consent' => $consent->id, 'period' => $this->period->id]))->assertNotFound();
            $this->post(route('backend.labor-profiles.store'), ['consent_id' => $consent->id, 'period_id' => $this->period->id])->assertNotFound();
        }
        $this->assertSame(0, LaborProfile::where('period_id', $this->period->id)->count());
    }

    public function test_saving_a_consent_can_continue_to_the_profile(): void
    {
        $this->actingAs($this->user('business_admin'));
        $form = ['full_name' => 'Nguyễn Tiếp', 'national_id' => '999966661005', 'proof_reference' => 'P-TIEP', 'signed_on' => today()->toDateString(), 'categories' => ['national_id', 'labor_profile'], 'next' => 'profile'];
        $response = $this->post(route('backend.paper-consents.store'), $form)->assertSessionHasNoErrors();
        $response->assertRedirect(route('backend.labor-profiles.create', ['consent' => Consent::where('proof_reference', 'P-TIEP')->sole()->id]));
        $this->assertStringNotContainsString('999966661005', $response->headers->get('Location'));
    }

    public function test_profile_page_explains_the_person_and_what_is_missing(): void
    {
        $this->actingAs($staff = $this->user('business_admin'));
        $jobs   = \Modules\RoleProfile\Models\JobCategory::where('level_depth', 4)->whereIn('code', ['2511', '5211'])->pluck('id', 'code');
        $person = $this->consent('999966661031')->person;
        $before = ReportingPeriod::create(['code' => 'TEST-TRUOC', 'name' => 'Kỳ trước đó', 'starts_on' => '2019-01-01', 'ends_on' => '2019-12-31']);
        LaborProfile::create(['person_id' => $person->id, 'period_id' => $before->id, 'birth_year' => 1990, 'employment_status' => 'employed', 'job_category_id' => $jobs['5211'], 'qualification_level' => 'college']);
        $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'birth_year' => 1990, 'employment_status' => 'unemployed', 'job_category_id' => $jobs['2511'], 'qualification_level' => 'college']);
        \App\Models\RecruitmentDemand::create(['organization_id' => $staff->organization_id, 'period_id' => $this->period->id, 'data_source_id' => \App\Models\DataSource::value('id'),
            'job_category_id' => $jobs['2511'], 'ward_code' => \App\Models\Ward::where('province_code', '25')->where('is_active', true)->value('ward_code'), 'quantity' => 7]);

        $page = $this->get(route('backend.labor-profiles.show', $profile))->assertOk();
        $page->assertSee('30 tuổi, đang thất nghiệp, tìm nghề')->assertSee('người này chưa đạt')->assertSee('cần tuyển 7 người nghề này')
            ->assertSee('Kỳ trước: Đang làm việc')->assertSee('(đang làm)')->assertSee('khác ở tình trạng việc làm, nghề đang tìm.')
            ->assertSee('Đã có 4/12 thông tin.')->assertSee('P-999966661031');
        $this->assertNotContains('formality', array_column($page->viewData('overview')->groups()['Việc làm'], 'field')); // đang thất nghiệp thì không hỏi
        $this->get(route('backend.labor-profiles.edit', $profile))->assertOk()->assertSee('Đã có 4/12 thông tin.')->assertSee('Kỳ trước: Đang làm việc');
        $this->assertSame(2, \DB::table('activity_log')->where('action', 'labor_profile.viewed')->where('subject_id', $profile->id)->count());

        // Phần đếm thông tin thiếu không nhắc tới dữ liệu nhạy cảm.
        $this->assertStringNotContainsString('Dân tộc', implode(' ', $page->viewData('overview')->missing()));
    }

    public function test_province_always_goes_with_the_ward(): void
    {
        $this->actingAs($staff = $this->user('business_admin'));
        $person  = $this->consent('999966661041')->person;
        $ward    = \App\Models\Ward::with('province')->where('province_code', '01')->where('is_active', true)->firstOrFail();
        $profile = LaborProfile::create(['person_id' => $person->id, 'period_id' => $this->period->id, 'birth_year' => 1990, 'ward_code' => $ward->ward_code]);
        $url     = route('backend.labor-profiles.update', $profile);

        // Sửa: chọn sẵn đúng tỉnh của xã đang lưu; trang xem ghi cả tỉnh.
        $this->get(route('backend.labor-profiles.edit', $profile))->assertOk()->assertSee('name="province_code"', false)
            ->assertSeeInOrder(['value="01"', 'selected', 'value="' . $ward->ward_code . '" selected'], false);
        $this->get(route('backend.labor-profiles.show', $profile))->assertSee($ward->name . ', ' . $ward->province->name);

        $this->put($url, ['birth_year' => 1990, 'province_code' => '25', 'ward_code' => $ward->ward_code])->assertSessionHasErrors('province_code');
        $this->put($url, ['birth_year' => 1990, 'province_code' => '01'])->assertSessionHasErrors('province_code');
        $this->assertSame($ward->ward_code, $profile->fresh()->ward_code);
        $this->put($url, ['birth_year' => 1990, 'province_code' => '01', 'ward_code' => $ward->ward_code])->assertSessionHasNoErrors();
        $this->put($url, ['birth_year' => 1990, 'province_code' => '25'])->assertSessionHasNoErrors(); // chưa có thông tin nơi ở
        $this->assertNull($profile->fresh()->ward_code);

        $demand = ['period_id' => $this->period->id, 'job_category_id' => \Modules\RoleProfile\Models\JobCategory::where('code', '2511')->value('id'), 'ward_code' => $ward->ward_code, 'quantity' => 2];
        $this->post(route('backend.recruitment-demands.store'), [...$demand, 'province_code' => '25'])->assertSessionHasErrors('province_code');
        $this->post(route('backend.recruitment-demands.store'), [...$demand, 'province_code' => '01'])->assertSessionHasNoErrors();
        $this->get(route('backend.recruitment-demands.index', ['period' => $this->period->id]))->assertOk()->assertSee($ward->province->name);
        $this->get(route('backend.supply-demand.index', ['period' => $this->period->id]))->assertOk()->assertSee($ward->fullName());
    }

    public function test_consent_pages_are_separate_and_tell_the_whole_story(): void
    {
        $this->actingAs($staff = $this->user('business_admin'));
        $this->get(route('backend.paper-consents.index'))->assertOk()->assertDontSee('name="national_id"', false);
        $this->get(route('backend.paper-consents.create'))->assertOk()->assertSee('name="national_id"', false);

        // Lưu rồi ghi tiếp: ở lại trang nhập. Phiếu không cho dùng thông tin lao động thì không chuyển sang nhập hồ sơ.
        $form = ['full_name' => 'Trần Trọn', 'national_id' => '999966661021', 'proof_reference' => 'P-CU', 'signed_on' => today()->subDays(3)->toDateString(), 'categories' => ['national_id']];
        $this->post(route('backend.paper-consents.store'), [...$form, 'next' => 'another'])->assertRedirect(route('backend.paper-consents.create'));
        $old = Consent::where('proof_reference', 'P-CU')->sole();
        $this->post(route('backend.paper-consents.store'), [...$form, 'proof_reference' => 'P-MOI', 'signed_on' => today()->toDateString(), 'expires_on' => today()->addDays(10)->toDateString(), 'next' => 'profile'])
            ->assertRedirect(route('backend.paper-consents.show', $new = Consent::where('proof_reference', 'P-MOI')->sole()));

        $in = fn (string $state) => $this->get(route('backend.paper-consents.index', ['state' => $state, 'q' => 'Trần Trọn']))->assertOk()->viewData('consents')->pluck('id')->all();
        $this->assertSame([$new->id], $in('active'));
        $this->assertSame([$new->id], $in('expiring'));
        $this->assertSame([$old->id], $in('ended'));
        $this->assertSame([], $in('waiting'));
        $this->get(route('backend.paper-consents.show', $old))->assertOk()->assertSee('Đã thay phiếu')->assertSee('thay bằng phiếu P-MOI')->assertDontSee('1021');

        $show = route('backend.paper-consents.show', $new);
        $this->get($show)->assertOk()->assertSee('••••1021')->assertDontSee('999966661021')->assertSee($staff->name)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseHas('activity_log', ['action' => 'consent.viewed', 'subject_id' => $new->id]);
        $this->from($show)->post(route('backend.paper-consents.withdraw', $new), ['reference' => 'YC-9'])->assertRedirect($show);
        $this->get($show)->assertSee('Đã rút lại')->assertSee('rút lại toàn bộ, phiếu yêu cầu YC-9, ' . $staff->name . ' ghi nhận')->assertDontSee('1021');

        $foreign = $this->consent('999966661022', Organization::where('is_system', true)->value('id'));
        $this->get(route('backend.paper-consents.show', $foreign))->assertNotFound();
        $this->actingAs($this->user('regulator'))->get($show)->assertForbidden();
    }

    public function test_lists_search_and_sort_on_the_server(): void
    {
        $this->actingAs($this->user('business_admin'));
        foreach (['999966661011' => 1999, '999966661012' => 1960, '999966661013' => 1980] as $number => $year) {
            LaborProfile::create(['person_id' => $this->consent((string) $number)->person_id, 'period_id' => $this->period->id, 'birth_year' => $year]);
        }
        $rows = fn (string $name, string $key, array $query) => $this->get(route("backend.{$name}.index", ['period' => $this->period->id, ...$query]))->assertOk()->viewData($key);

        $this->assertSame([1960, 1980, 1999], $rows('labor-profiles', 'profiles', ['sort' => 'birth', 'dir' => 'asc'])->pluck('birth_year')->all());
        $this->assertSame([1980], $rows('labor-profiles', 'profiles', ['q' => '661013'])->pluck('birth_year')->all());
        $this->assertSame(0, $rows('labor-profiles', 'profiles', ['q' => '%'])->total()); // ký tự đại diện chỉ là chữ thường
        $this->assertSame(3, $rows('labor-profiles', 'profiles', ['sort' => 'person_id; drop', 'size' => 9999, 'q' => ['x']])->total());
        $this->assertSame(['P-999966661012'], $rows('paper-consents', 'consents', ['q' => 'P-999966661012'])->pluck('proof_reference')->all());

        // Mọi cột bấm sắp xếp được trên bảng đều được máy chủ hiểu.
        foreach (['paper-consents', 'labor-profiles', 'recruitment-demands', 'training-data'] as $name) {
            foreach ($name === 'training-data' ? [['type' => 'offerings'], ['type' => 'equipment']] : [[]] as $query) {
                $url = fn (array $more = []) => route("backend.{$name}.index", ['period' => $this->period->id, ...$query, ...$more]);
                preg_match_all('/data-sort="(\w+)"/', $this->get($url())->content(), $found);
                $this->assertNotEmpty($found[1]);
                foreach ($found[1] as $sort) {
                    $this->get($url(['sort' => $sort, 'dir' => 'desc', 'q' => 'a']))->assertOk();
                }
            }
        }
    }

    public function test_bar_only_counts_steps_the_viewer_may_open(): void
    {
        $this->consent('999966661006');
        $hints = function (string $role) {
            $this->actingAs($user = $this->user($role))->get(route('backend.dashboard'));

            return array_column(app(PeriodFlow::class)->steps($user, $this->period), 'hint', 'route');
        };
        $admin = $hints('business_admin');
        $this->assertStringContainsString('người chưa có hồ sơ', $admin['backend.paper-consents.index']);
        $this->assertSame('Chưa có số liệu', $admin['backend.recruitment-demands.index']);

        $center = $hints('training_center');
        $this->assertSame('Chưa có số liệu', $center['backend.training-data.index']);
        $this->assertSame(['backend.training-data.index'], array_keys(array_filter($center)));
    }
}

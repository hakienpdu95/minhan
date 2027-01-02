<?php

namespace Tests\Feature;

use App\Enums\RequirementOutcome as Outcome;
use App\Models\AcademicMajor;
use App\Models\Candidate;
use App\Models\ForeignLanguageCertificate;
use App\Models\User;
use App\Services\CandidateMatcher;
use App\Support\CandidateStanding;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RoleProfile\Actions\CreateNewRoleProfileVersionAction;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\TestCase;

/** Chạy trên DB dev, chỉ rollback bằng transaction. */
class CandidateTest extends TestCase
{
    use DatabaseTransactions;

    private RoleProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('sample:pilot-positions')->assertSuccessful();
        $this->artisan('sample:candidates --remove')->assertSuccessful();
        $this->profile = RoleProfile::whereHas('jobPosition', fn ($q) => $q->where('code', 'MAU-01'))->oldest()->firstOrFail();
        $this->profile->requirements()->delete();
    }

    private function user(string $role): User
    {
        $user = User::where('email', "{$role}@demo.test")->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user;
    }

    private function need(array $attributes)
    {
        return $this->profile->requirements()->create($attributes + ['level' => 'mandatory', 'confirmed_by' => $this->user('business_admin')->id, 'confirmed_at' => now()]);
    }

    private function candidate(array ...$claims): Candidate
    {
        $candidate = Candidate::register(['role_profile_id' => $this->profile->id, 'applied_on' => '2026-06-30']);
        $candidate->qualifications()->createMany($claims);

        return $candidate;
    }

    private function outcomes(Candidate $candidate): array
    {
        return app(CandidateMatcher::class)->compare(Candidate::with(CandidateMatcher::RELATIONS)->findOrFail($candidate->id))->map(fn ($group) => $group['outcome']->value)->all();
    }

    private function major(string $level, string $code): string
    {
        return AcademicMajor::where(['education_level' => $level, 'code' => $code])->sole()->id;
    }

    private function job(string $code): string
    {
        return JobCategory::where('code', $code)->sole()->id;
    }

    private function certificate(string $code): string
    {
        return ForeignLanguageCertificate::where('code', $code)->sole()->id;
    }

    public function test_education_needs_level_and_field_on_the_same_degree(): void
    {
        $this->need(['type' => 'education', 'education_level' => 'bachelor', 'academic_major_id' => $this->major('bachelor', '75202')]);
        $degree = fn (string $level, ?string $code, string $on = '2020-06-30') => ['type' => 'education', 'education_level' => $level, 'academic_major_id' => $code ? $this->major($level, $code) : null, 'starts_on' => $on];
        foreach ([
            'met'     => [[$degree('bachelor', '7520207')]],
            'review'  => [[$degree('bachelor', null)], [$degree('bachelor', '7520103')]],
            'missing' => [
                [], [$degree('college', '520225')], [$degree('bachelor', '7380101')],
                [$degree('college', '520225'), $degree('master', '8380101')], // đúng ngành ở bằng này, đủ trình độ ở bằng kia
                [$degree('bachelor', '7520207', '2026-07-01')],               // cấp sau ngày dự tuyển
            ],
        ] as $expected => $cases) {
            foreach ($cases as $i => $claims) {
                $this->assertSame([$expected], $this->outcomes($this->candidate(...$claims)), "{$expected} #{$i}");
            }
        }
        $this->profile->requirements()->update(['academic_major_id' => $this->major('bachelor', '7380101')]);
        $this->assertSame(['met'], $this->outcomes($this->candidate($degree('master', '8380101')))); // bậc cao hơn, cùng ngành
    }

    public function test_certificate_expiry_and_similar_ones(): void
    {
        $this->need(['type' => 'certificate', 'language_certificate_id' => $this->certificate('TIENG_ANH_IELTS')]);
        $this->need(['type' => 'certificate', 'name' => 'Đấu thầu cơ bản']);
        $ielts = fn (?string $to, string $code = 'TIENG_ANH_IELTS') => ['type' => 'certificate', 'language_certificate_id' => $this->certificate($code), 'starts_on' => '2024-01-01', 'ends_on' => $to];
        $named = fn (string $name) => ['type' => 'certificate', 'name' => $name];

        $this->assertSame(['met', 'met'], $this->outcomes($this->candidate($ielts('2026-06-30'), $named(' đấu  THẦU cơ bản'))));
        $this->assertSame(['missing', 'missing'], $this->outcomes($this->candidate($ielts('2026-06-29'))));
        $this->assertSame(['review', 'review'], $this->outcomes($this->candidate($ielts(null, 'TIENG_ANH_TOEFL_IBT'), $named('Đấu thầu nâng cao'))));
    }

    public function test_experience_merges_overlaps_and_flags_other_jobs(): void
    {
        $this->need(['type' => 'experience', 'job_category_id' => $this->job('2152'), 'min_months' => 24]);
        $work = fn (string $job, string $from, ?string $to) => ['type' => 'experience', 'job_category_id' => $this->job($job), 'starts_on' => $from, 'ends_on' => $to];

        $this->assertSame(['met'], $this->outcomes($this->candidate($work('2152', '2024-07-01', null)))); // đủ đúng 24 tháng
        $this->assertSame(['missing'], $this->outcomes($this->candidate($work('2152', '2024-07-02', null))));
        $this->assertSame(['met'], $this->outcomes($this->candidate($work('2152', '2023-01-01', '2023-12-31'), $work('2152', '2025-01-01', '2025-12-31'))));
        $this->assertSame(['missing'], $this->outcomes($this->candidate($work('2152', '2025-01-01', '2026-03-31'), $work('2152', '2025-02-01', '2026-02-28')))); // chồng nhau
        $this->assertSame(['review'], $this->outcomes($this->candidate($work('2512', '2020-01-01', '2025-12-31'))));
        $this->assertSame(['missing'], $this->outcomes($this->candidate($work('2152', '2026-01-01', '2030-01-01')))); // không tính quá ngày dự tuyển
    }

    public function test_equivalents_and_unconfirmed_conditions(): void
    {
        $base = $this->need(['type' => 'education', 'education_level' => 'bachelor']);
        $alt  = $this->need(['type' => 'certificate', 'name' => 'Nghề bậc 5', 'level' => 'equivalent', 'alternative_of_id' => $base->id]);
        $this->need(['type' => 'other', 'name' => 'Làm ca', 'level' => 'preferred']);
        $this->need(['type' => 'education', 'education_level' => 'doctorate', 'confirmed_by' => null, 'confirmed_at' => null]);

        $candidate = $this->candidate(['type' => 'certificate', 'name' => 'Nghề bậc 5']);
        $this->assertSame(['met', 'review'], $this->outcomes($candidate));
        $alt->update(['name' => 'Nghề bậc 6']);
        $this->assertNull($alt->refresh()->confirmed_at); // sửa nội dung thì phải xác nhận lại
        $this->assertSame(['missing', 'review'], $this->outcomes($candidate));
    }

    public function test_review_replaces_result_until_claims_change(): void
    {
        $need      = $this->need(['type' => 'education', 'education_level' => 'bachelor', 'academic_major_id' => $this->major('bachelor', '75202')]);
        $candidate = $this->candidate(['type' => 'education', 'education_level' => 'bachelor']);
        $this->assertSame(['review'], $this->outcomes($candidate));
        $this->actingAs($this->user('business_admin'));

        $page = $this->get(route('backend.candidates.show', $candidate))->assertOk()->assertSee('Cần người xem')->getContent();
        $this->assertSame(1, preg_match('/name="fingerprint" value="(\w{40})"/', $page, $m));
        $url = route('backend.candidates.review', [$candidate, $need]);
        $this->put($url, ['outcome' => 'met', 'fingerprint' => $m[1]])->assertSessionHasErrors('note');
        $this->put($url, ['outcome' => 'review', 'note' => 'x', 'fingerprint' => $m[1]])->assertSessionHasErrors('outcome');
        $this->put($url, ['outcome' => 'met', 'note' => 'Bảng điểm ghi ngành điện tử', 'fingerprint' => $m[1]])->assertSessionHasNoErrors();
        $this->assertSame(['met'], $this->outcomes($candidate));
        $this->delete(route('backend.role-profiles.requirements.destroy', [$this->profile, $need]))->assertSessionHasErrors('requirement');

        // Loại khác thay đổi thì giữ kết luận; cùng loại thay đổi thì kết luận hết giá trị.
        $candidate->qualifications()->create(['type' => 'certificate', 'name' => 'Khác']);
        $this->assertSame(['met'], $this->outcomes($candidate));
        $candidate->qualifications()->where('type', 'education')->update(['academic_major_id' => $this->major('bachelor', '7380101')]);
        $this->assertSame(['missing'], $this->outcomes($candidate));
        $this->get(route('backend.candidates.show', $candidate))->assertSee('Kết luận cũ');
        $this->put($url, ['outcome' => 'met', 'note' => 'cũ', 'fingerprint' => $m[1]])->assertSessionHasErrors();
        $this->assertSame(['missing'], $this->outcomes($candidate));

        $this->delete(route('backend.candidates.destroy', $candidate))->assertRedirect(route('backend.candidates.index'));
        $this->assertDatabaseMissing('candidate_reviews', ['candidate_id' => $candidate->id]);
    }

    public function test_screens_create_and_confirm(): void
    {
        $this->actingAs($this->user('business_admin'));
        $store = route('backend.role-profiles.requirements.store', $this->profile);
        $this->post($store, ['type' => 'education', 'level' => 'mandatory'])->assertSessionHasErrors('education_level');
        $this->post($store, ['type' => 'certificate', 'level' => 'mandatory'])->assertSessionHasErrors('name');
        $this->post($store, ['type' => 'experience', 'level' => 'mandatory'])->assertSessionHasErrors('min_months');
        $this->post($store, ['type' => 'other', 'level' => 'equivalent', 'name' => 'x'])->assertSessionHasErrors('alternative_of_id');
        $this->post($store, ['type' => 'education', 'level' => 'mandatory', 'education_level' => 'bachelor', 'min_months' => 5, 'name' => 'lẫn'])->assertSessionHasNoErrors();
        $need = $this->profile->requirements()->sole();
        $this->assertSame([null, null, null], [$need->min_months, $need->name, $need->confirmed_at]);

        $create = ['role_profile_id' => $this->profile->id, 'applied_on' => today()->toDateString()];
        $this->post(route('backend.candidates.store'), $create)->assertNotFound(); // chưa có điều kiện nào được xác nhận
        $this->post(route('backend.role-profiles.requirements.confirm', [$this->profile, $need]))->assertSessionHasNoErrors();
        $this->get(route('backend.role-profiles.edit', $this->profile))->assertOk()->assertSee('Đại học trở lên')->assertSee('Điều kiện đầu vào');
        $this->post(route('backend.candidates.store'), $create)->assertNotFound(); // còn là bản nháp
        $this->get(route('backend.candidates.index'))->assertOk()->assertSee('Chưa có hồ sơ vị trí nào đang hiệu lực');
        DB::table('role_profiles')->where('id', $this->profile->id)->update(['status' => 'active', 'position_name_snapshot' => 'Tên lúc ban hành']);
        $this->post(route('backend.candidates.store'), ['applied_on' => today()->addDay()->toDateString()] + $create)->assertSessionHasErrors('applied_on');
        $this->post(route('backend.candidates.store'), $create + ['full_name' => 'Người Thật', 'code' => 'UV-9'])->assertSessionHasNoErrors();
        $candidate = Candidate::latest()->orderByDesc('code')->firstOrFail();
        $this->assertMatchesRegularExpression('/^UV-MAU-\d{5}$/', $candidate->code);

        $claim = route('backend.candidates.qualifications.store', $candidate);
        $this->post($claim, ['type' => 'other', 'name' => 'x'])->assertSessionHasErrors('type');
        $this->post($claim, ['type' => 'experience'])->assertSessionHasErrors('starts_on');
        $this->post($claim, ['type' => 'certificate', 'name' => 'x', 'starts_on' => '2025-02-01', 'ends_on' => '2025-01-01'])->assertSessionHasErrors('ends_on');
        $this->post($claim, ['type' => 'education', 'education_level' => 'master', 'starts_on' => '2020-01-01'])->assertSessionHasNoErrors();
        $this->get(route('backend.candidates.show', $candidate))->assertOk()->assertSee('Thạc sĩ')->assertSee('Đạt điều kiện bắt buộc duy nhất')->assertSee('Tên lúc ban hành');
        $this->get(route('backend.candidates.index', ['profile' => $this->profile->id]))->assertOk()->assertSee($candidate->code);
        $this->delete(route('backend.candidates.qualifications.destroy', [$candidate, $candidate->qualifications()->sole()]))->assertSessionHasNoErrors();
        $this->assertSame(['missing'], $this->outcomes($candidate));
    }

    private function standing(Candidate $candidate): CandidateStanding
    {
        $fresh = Candidate::with(CandidateMatcher::RELATIONS)->findOrFail($candidate->id);

        return new CandidateStanding($fresh, app(CandidateMatcher::class)->compare($fresh));
    }

    public function test_standing_names_what_blocks_and_never_overstates(): void
    {
        $degree = $this->need(['type' => 'education', 'education_level' => 'bachelor']);
        $this->need(['type' => 'other', 'name' => 'Làm ca', 'level' => 'preferred']);
        $claim = ['type' => 'education', 'education_level' => 'bachelor'];

        $this->assertSame('undeclared', $this->standing($this->candidate())->group);
        $short = $this->standing($this->candidate(['education_level' => 'college'] + $claim));
        $this->assertSame(['missing', 1, 0], [$short->group, $short->missing, $short->met]);
        $this->assertStringStartsWith('Thiếu: Đại học', $short->obstacles()->sole());
        $this->assertSame('met', $this->standing($full = $this->candidate($claim))->group); // điều kiện ưu tiên chờ xem không chặn

        // Còn điều kiện bắt buộc chưa xác nhận thì không được nói là đủ.
        $open = $this->need(['type' => 'education', 'education_level' => 'doctorate', 'confirmed_by' => null, 'confirmed_at' => null]);
        $this->assertSame('review', $this->standing($full)->group);
        $this->assertStringContainsString('chưa xác nhận', $this->standing($full)->headline());
        $open->delete();

        // Đạt nhờ điều kiện tương đương thì điều kiện gốc không còn là việc phải làm.
        $this->need(['type' => 'certificate', 'name' => 'Nghề bậc 5', 'level' => 'equivalent', 'alternative_of_id' => $degree->id]);
        $equal = $this->candidate(['type' => 'certificate', 'name' => 'Nghề bậc 5']);
        $this->assertSame(['met', 1], [$this->standing($equal)->group, $this->standing($equal)->required]);
        $this->actingAs($this->user('business_admin'))->get(route('backend.candidates.show', $equal))->assertOk()->assertSee('Đạt điều kiện bắt buộc duy nhất')->assertSee('Đạt 1/1');

        $this->profile->requirements()->update(['confirmed_by' => null, 'confirmed_at' => null]);
        $this->get(route('backend.candidates.show', $equal))->assertOk()->assertSee('chưa đối chiếu được');
    }

    public function test_list_groups_filters_and_position_summary(): void
    {
        $this->artisan('sample:candidates')->assertSuccessful();
        $this->actingAs($this->user('business_admin'));
        $list = fn (array $query = []) => $this->get(route('backend.candidates.index', $query))->assertOk();
        $rows = fn (array $query) => $list(['profile' => $this->profile->id] + $query)->viewData('candidates');

        $page = $list(['profile' => $this->profile->id]);
        $this->assertEquals(['met' => 2, 'missing' => 2, 'undeclared' => 1], $page->viewData('counts')->all());
        $this->assertSame(['undeclared', 'missing', 'missing', 'met', 'met'], $page->viewData('candidates')->pluck('group')->all());
        foreach ($page->viewData('counts') as $group => $count) {
            $this->assertSame($count, $rows(['group' => $group])->total());
        }
        $this->assertSame([3, 5], [$page->viewData('needs')[0]['counts']['met'], $page->viewData('needs')[0]['total']]); // gồm người đạt nhờ ngành tương đương
        $codes = $rows(['sort' => 'code'])->pluck('candidate.code');
        $this->assertSame($codes->sort()->values()->all(), $codes->all());
        $this->assertSame(1, $rows(['q' => mb_strtolower($codes[0])])->total());
        $list(['q' => 'không có ai'])->assertSee('Không có ứng viên nào khớp');
        $list(['profile' => 'la', 'group' => 'la', 'page' => '-2']);
        $this->get('/dashboard/candidates?q[]=x&profile[]=y')->assertOk();
    }

    public function test_only_own_organization_and_permitted_roles(): void
    {
        $this->need(['type' => 'education', 'education_level' => 'bachelor']);
        $candidate = $this->candidate();
        $manager   = $this->user('org_manager');
        $this->actingAs($manager)->get(route('backend.candidates.show', $candidate))->assertOk();

        $other = DB::table('organizations')->where('id', '!=', $this->profile->organization_id)->value('id');
        DB::table('role_profiles')->where('id', $this->profile->id)->update(['organization_id' => $other]);
        $this->get(route('backend.candidates.show', $candidate))->assertNotFound();
        $this->delete(route('backend.candidates.destroy', $candidate))->assertNotFound();
        $this->get(route('backend.candidates.index'))->assertOk()->assertDontSee($candidate->code);
        $this->post(route('backend.candidates.store'), ['role_profile_id' => $this->profile->id, 'applied_on' => '2026-01-01'])->assertNotFound();
        $this->actingAs($this->user('training_center'))->get(route('backend.candidates.index'))->assertForbidden();
        $this->actingAs(User::where('email', 'super-admin@system.local')->firstOrFail()->forceFill(['two_factor_confirmed_at' => now()]))->get(route('backend.candidates.show', $candidate))->assertOk();
    }

    public function test_database_refuses_real_candidates(): void
    {
        foreach (['candidates', 'candidate_qualifications'] as $table) {
            $this->assertEmpty(array_intersect(Schema::getColumnListing($table), ['full_name', 'email', 'phone', 'person_id', 'labor_profile_id', 'national_id', 'identifier_hash']));
        }
        $candidate = $this->candidate();
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('candidates_synthetic_only');
        DB::table('candidates')->where('id', $candidate->id)->update(['code' => 'UV-00001']);
    }

    public function test_new_version_copies_conditions(): void
    {
        $base = $this->need(['type' => 'education', 'education_level' => 'bachelor']);
        $this->need(['type' => 'other', 'name' => 'Tương đương', 'level' => 'equivalent', 'alternative_of_id' => $base->id]);
        $this->actingAs($this->user('business_admin'));
        $this->profile->update(['status' => 'active']);
        $copy = app(CreateNewRoleProfileVersionAction::class)->handle($this->profile->refresh(), 'Thử');
        $new  = $copy->requirements()->get();
        $this->assertCount(2, $new);
        $this->assertSame($new->firstWhere('alternative_of_id', null)->id, $new->whereNotNull('alternative_of_id')->sole()->alternative_of_id);
        $this->assertNotSame($base->id, $new->firstWhere('alternative_of_id', null)->id);
    }

    public function test_sample_command(): void
    {
        $this->artisan('sample:candidates')->assertSuccessful();
        $this->artisan('sample:candidates')->assertSuccessful();
        $candidates = Candidate::where('role_profile_id', $this->profile->id)->orderBy('code')->get();
        $this->assertSame([
            ['met', 'met', 'met', 'review'], ['met', 'met', 'missing', 'review'], ['met', 'missing', 'review', 'review'],
            ['missing', 'review', 'missing', 'review'], ['missing', 'missing', 'missing', 'review'],
        ], $candidates->map(fn ($candidate) => $this->outcomes($candidate))->all());
        $this->artisan('sample:candidates --remove')->assertSuccessful();
        $this->assertSame([0, 0], [Candidate::where('role_profile_id', $this->profile->id)->count(), $this->profile->requirements()->count()]);
        $this->app['env'] = 'production';
        $this->artisan('sample:candidates')->assertFailed();
        $this->app['env'] = 'testing';
    }
}

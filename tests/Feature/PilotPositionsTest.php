<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\RecruitmentDemand;
use App\Models\User;
use App\Services\JobRequirementHints;
use App\Services\SupplyDemandReport;
use App\Shared\Tenancy\Models\Organization;
use Database\Seeders\LaborMockSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Tests\TestCase;

/** Chạy trên DB dev, chỉ rollback bằng transaction. */
class PilotPositionsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('sample:core-twin --remove')->assertSuccessful(); // 17 người mẫu dùng lại lao động mẫu nghề kho
        $this->artisan('sample:candidates --remove')->assertSuccessful();
        $this->artisan('sample:training-exchange --remove')->assertSuccessful(); // đơn đặt hàng mẫu giữ nhu cầu ở trạng thái đã xác nhận
    }

    private function positions()
    {
        return JobPosition::withTrashed()->where('code', 'like', 'MAU-%');
    }

    private function demands()
    {
        return RecruitmentDemand::withoutTenant()->whereHas('competencies', fn ($q) => $q->where('code', 'like', 'PT-%'));
    }

    private function fresh(): void
    {
        $this->positions()->exists() && $this->artisan('sample:pilot-positions --remove')->assertSuccessful();
        $this->artisan('sample:pilot-positions')->assertSuccessful();
    }

    public function test_samples_are_labelled_draft_and_isolated(): void
    {
        $this->fresh();
        $positions = $this->positions()->with(['roleProfiles.competencies.competency', 'jobCategory', 'organization'])->get();
        $this->assertCount(8, $positions);
        foreach ($positions as $position) {
            $profile = $position->roleProfiles->sole();
            $this->assertSame(['demo', 4, 'draft'], [$position->organization->slug, $position->jobCategory->level_depth, $profile->status->value]);
            $this->assertStringContainsString('(dữ liệu mẫu)', $position->name);
            $this->assertStringContainsString('chờ Sở', $profile->responsibility_scope);
            $this->assertGreaterThanOrEqual(4, $profile->competencies->count());
            $this->assertTrue($profile->competencies->contains('is_mandatory', true));
            foreach ($profile->competencies as $c) {
                $this->assertStringStartsWith('PT-', $c->competency->code);
                $this->assertTrue(1 <= $c->min_level && $c->min_level <= $c->target_level && $c->target_level <= 5);
            }
        }
        $this->assertSame(8, $positions->unique('job_category_id')->count());

        $demands = $this->demands()->with(['dataSource', 'competencies', 'period'])->get();
        $this->assertCount(24, $demands);
        foreach ($demands as $demand) {
            $this->assertSame(['mock', 'MOCK-2027', 'du_kien'], [$demand->dataSource->source_type->value, $demand->period->code, $demand->status->value]);
            $expected = $positions->firstWhere('job_category_id', $demand->job_category_id)->roleProfiles->sole()->competencies->pluck('min_level', 'competency_id')->sortKeys()->all();
            $this->assertSame($expected, $demand->competencies->mapWithKeys(fn ($c) => [$c->id => $c->pivot->min_level])->sortKeys()->all());
        }

        // Người lao động mẫu: số giả lập, đúng nghề thí điểm, đủ đông để không nghề nào bị ẩn.
        $workers = LaborProfile::whereHas('person.consents', fn ($q) => $q->where('proof_reference', 'PHIEU-MAU-THI-DIEM'))->with(['person.identifiers', 'period'])->get();
        $this->assertCount(161, $workers);
        foreach ($workers as $worker) {
            $this->assertTrue($worker->is_synthetic);
            $this->assertStringStartsWith('99998', $worker->person->identifiers->sole()->value_encrypted);
            $this->assertSame('MOCK-2027', $worker->period->code);
        }
        $this->assertEqualsCanonicalizing($positions->pluck('job_category_id')->all(), $workers->pluck('job_category_id')->unique()->values()->all());
        $rows = array_column(app(SupplyDemandReport::class)->forPeriod($workers[0]->period, null)['matches'], null, 'key');
        foreach ($positions as $position) {
            $this->assertNotNull($rows[$position->jobCategory->code]['gap']);
        }

        // Hồ sơ mẫu còn nháp nên không gợi ý cho người nhập số liệu thật.
        $org = Organization::where('slug', 'demo')->value('id');
        $this->assertSame([], app(JobRequirementHints::class)->for(JobCategory::where('code', '2152')->firstOrFail(), $org)['competencies']);
        $this->assertFalse(app(JobRequirementHints::class)->competencies($org)->contains(fn ($c) => str_starts_with($c->code, 'PT-')));
    }

    public function test_rerun_and_labor_seeder_keep_rows_and_remove_is_clean(): void
    {
        $count = fn () => [DB::table('job_positions')->count(), DB::table('role_profiles')->count(), DB::table('role_profile_competencies')->count(), DB::table('recruitment_demands')->count(), DB::table('recruitment_demand_competencies')->count(),
            DB::table('persons')->count(), DB::table('person_identifiers')->count(), DB::table('consents')->count(), DB::table('consent_scopes')->count(), DB::table('labor_profiles')->count()];
        $this->positions()->exists() && $this->artisan('sample:pilot-positions --remove')->assertSuccessful();
        $before = $count();
        $this->artisan('sample:pilot-positions')->assertSuccessful();
        $loaded = $count();
        $row    = $this->demands()->firstOrFail();
        $row->update(['quantity' => 77]);
        $this->artisan('sample:pilot-positions')->assertSuccessful();
        $this->seed(LaborMockSeeder::class);
        $this->assertSame($loaded, $count());
        $this->assertSame(77, RecruitmentDemand::withoutTenant()->find($row->id)->quantity);

        $this->artisan('sample:pilot-positions --remove')->assertSuccessful();
        $this->assertSame($before, $count());
        $this->assertFalse($this->positions()->exists());
    }

    public function test_remove_refuses_when_samples_are_in_use(): void
    {
        $this->fresh();
        $demand = $this->demands()->firstOrFail();
        $demand->confirm(User::where('email', 'regulator@demo.test')->firstOrFail());
        $this->artisan('sample:pilot-positions --remove')->assertFailed();
        $demand->reopen();
        DB::table('memberships')->limit(1)->update(['position_id' => $this->positions()->value('id')]);
        $this->artisan('sample:pilot-positions --remove')->assertFailed();
        $this->assertSame([8, 24], [$this->positions()->count(), $this->demands()->count()]);
    }

    public function test_remove_refuses_when_a_sample_person_has_other_data(): void
    {
        $this->fresh();
        $person = Person::whereHas('consents', fn ($q) => $q->where('proof_reference', 'PHIEU-MAU-THI-DIEM'))->firstOrFail();
        $member = DB::table('memberships')->first();
        DB::table('memberships')->where('id', $member->id)->update(['person_id' => $person->id]);
        $this->artisan('sample:pilot-positions --remove')->assertFailed();
        DB::table('memberships')->where('id', $member->id)->update(['person_id' => $member->person_id]);

        // Tổ chức khác cũng được người này đồng ý: phiếu đó không phải của dữ liệu mẫu.
        Consent::grant($person, Organization::where('is_system', true)->firstOrFail(), ConsentPurpose::LaborStatistics, [DataCategory::LaborProfile], 'v1', 'PHIEU-KHAC');
        $this->artisan('sample:pilot-positions --remove')->assertFailed();
        $this->assertSame(8, $this->positions()->count());
        $this->assertTrue($person->laborProfiles()->exists());
    }

    public function test_standards_can_be_picked_on_the_role_profile_screen(): void
    {
        $this->fresh();
        $user = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user);
        [$first, $second] = $this->positions()->orderBy('code')->limit(2)->get()->map(fn ($p) => $p->roleProfiles()->sole())->all();
        $has  = $first->competencies()->firstOrFail();
        $free = Competency::where('code', 'PT-8.01')->firstOrFail();
        $url  = route('backend.role-profiles.competencies.store', $first);
        $edit = fn () => $this->get(route('backend.role-profiles.edit', $first))->assertOk();
        $edit()->assertSee("value=\"{$free->id}\"", false)->assertDontSee("value=\"{$has->competency_id}\"", false)->assertSee('PT-8.01 – Năng lực phát triển xanh');

        $levels = ['min_level' => 2, 'target_level' => 3, 'is_mandatory' => 1];
        $this->post($url, ['competency_id' => $free->id, 'competency_label' => 'Tên khác', ...$levels])->assertSessionHasNoErrors();
        $row = $first->competencies()->where('competency_id', $free->id)->sole();
        $this->assertSame('PT-8.01 – Năng lực phát triển xanh', $row->competency_label);
        $edit()->assertDontSee("value=\"{$free->id}\"", false);
        $this->post($url, ['competency_id' => $free->id, ...$levels])->assertSessionHasErrors('competency_id'); // trùng
        $this->post($url, ['competency_id' => '', 'competency_label' => 'Nhập tay', ...$levels])->assertSessionHasErrors('competency_id'); // chỉ chọn từ khung
        $foreign = Competency::create(['domain_id' => $free->domain_id, 'code' => 'T-X', 'name' => 'X']); // không nằm trong khung nào
        $this->post($url, ['competency_id' => $foreign->id, ...$levels])->assertSessionHasErrors('competency_id');

        // Không xóa được dòng của hồ sơ khác qua đường dẫn của hồ sơ này.
        $this->delete(route('backend.role-profiles.competencies.destroy', [$second, $row]))->assertNotFound();
        $this->delete(route('backend.role-profiles.competencies.destroy', [$first, $row]))->assertSessionHasNoErrors();
        $this->assertModelMissing($row);

        // Hồ sơ được đưa vào hiệu lực thì vẫn không gợi ý bộ chuẩn nháp, vì nhập nhu cầu sẽ bị từ chối.
        $first->update(['status' => 'active']);
        $this->assertSame([], app(JobRequirementHints::class)->for(JobCategory::where('code', '2152')->firstOrFail(), $first->organization_id)['competencies']);
    }

    public function test_production_is_refused(): void
    {
        $this->app['env'] = 'production';
        $before = $this->positions()->count();
        $this->artisan('sample:pilot-positions')->assertFailed();
        $this->app['env'] = 'testing';
        $this->assertSame($before, $this->positions()->count());
    }

    public function test_editing_a_sample_demand_keeps_draft_competencies(): void
    {
        $this->fresh();
        $demand = $this->demands()->with('competencies')->firstOrFail();
        $user   = User::where('email', 'org_manager@demo.test')->firstOrFail();
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user);
        $levels = fn () => $demand->competencies()->get()->mapWithKeys(fn ($c) => [$c->id => $c->pivot->min_level])->sortKeys()->all();
        $ids    = $demand->competencies->modelKeys();
        $before = $levels();

        $page = $this->get(route('backend.recruitment-demands.edit', $demand))->assertOk();
        $this->get(route('backend.recruitment-demands.show', $demand))->assertOk()->assertSee($demand->dataSource->name);
        foreach ($ids as $id) {
            $page->assertSee("value=\"{$id}\" selected", false);
        }
        $save = fn (array $ids) => $this->put(route('backend.recruitment-demands.update', $demand), ['quantity' => 5, 'has_competencies' => 1, 'competency_ids' => $ids]);
        $active = Competency::whereNull('owner_org_id')->whereHas('versions', fn ($q) => $q->where('status', 'active'))->firstOrFail();
        $save([...$ids, $active->id])->assertSessionHasNoErrors();
        $this->assertSame($before, array_intersect_key($levels(), $before));
        $this->assertCount(count($ids) + 1, $levels());

        $other = Competency::where('code', 'like', 'PT-%')->whereNotIn('id', $ids)->firstOrFail(); // bộ chuẩn nháp khác thì vẫn không gắn được
        $save([...$ids, $other->id])->assertSessionHasErrors();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DataSourceType;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\User;
use App\Services\Import\LaborProfileImporter;
use App\Services\Import\RecruitmentDemandImporter;
use App\Shared\Tenancy\Models\Organization;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\CompetencyFramework\Models\Competency;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\RoleProfile;
use Tests\TestCase;

/** Trình độ, BHXH, nhu cầu học nghề, lương, kỹ năng, thời điểm. Chạy trên DB dev, chỉ rollback bằng transaction. */
class SupplyDemandDetailsTest extends TestCase
{
    use DatabaseTransactions;

    private User $staff;

    private Organization $org;

    private ReportingPeriod $period;

    private DataSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = User::where('email', 'business_admin@demo.test')->firstOrFail();
        $this->staff->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->org    = Organization::findOrFail($this->staff->organization_id);
        $this->period = ReportingPeriod::create(['code' => 'TEST-B10', 'name' => 'T', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->refresh();
        $this->source = DataSource::create(['code' => 'TEST-CT', 'name' => 'T', 'source_type' => DataSourceType::Mock]);
        $this->actingAs($this->staff);
    }

    private function major(string $level): AcademicMajor
    {
        return AcademicMajor::where('education_level', $level)->where('major_level', 3)->where('is_active', true)->orderBy('code')->firstOrFail();
    }

    private function profile(string $number = '999944440001'): LaborProfile
    {
        return LaborProfile::create(['person_id' => $this->person($number)->id, 'period_id' => $this->period->id, 'birth_year' => 1990]);
    }

    private function person(string $number): Person
    {
        if ($found = PersonIdentifier::findPersonByValue($number)) {
            return $found;
        }
        $person = Person::create(['full_name' => 'Người thử']);
        Consent::grant($person, $this->org, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'v1', 'P');
        PersonIdentifier::register($person, $number);

        return $person;
    }

    private function import(string $content, bool $labor): array
    {
        $file = tempnam(sys_get_temp_dir(), 'ct');
        file_put_contents($file, $content);
        try {
            $batch = $labor
                ? app(LaborProfileImporter::class)->import($this->org, $this->source, $this->period, $file, now(), $this->staff)
                : app(RecruitmentDemandImporter::class)->import($this->source, $this->period, $file, now(), $this->staff);
        } finally {
            unlink($file);
        }

        return [$batch->rows_created, $batch->rows_updated, $batch->rows_duplicate, $batch->rows_error];
    }

    public function test_labor_form_saves_and_checks_new_fields(): void
    {
        $profile = $this->profile();
        $url     = route('backend.labor-profiles.update', $profile);
        [$college, $bachelor] = [$this->major('college'), $this->major('bachelor')];
        $bad = [
            ['qualification_level' => 'college', 'academic_major_id' => $bachelor->id],
            ['qualification_level' => 'trained_uncertified', 'academic_major_id' => $college->id],
            ['academic_major_id' => $college->id],
            ['qualification_level' => 'college', 'academic_major_id' => AcademicMajor::where('education_level', 'college')->where('major_level', 1)->value('id')],
            ['wants_training' => '0', 'training_major_id' => $college->id],
            ['wants_training' => '1', 'training_major_id' => $bachelor->id],
            ['employment_status' => 'unemployed', 'social_insurance' => 'compulsory'],
            ['qualification_level' => 'x'], ['digital_skill_level' => 'x'], ['social_insurance' => 'x'],
        ];
        foreach ($bad as $data) {
            $this->put($url, $data)->assertSessionHasErrors();
        }
        $this->assertNull($profile->fresh()->qualification_level);

        $this->put($url, ['employment_status' => 'employed', 'qualification_level' => 'college', 'academic_major_id' => $college->id, 'digital_skill_level' => 'basic',
            'social_insurance' => 'compulsory', 'wants_training' => '1', 'training_major_id' => $college->id])->assertSessionHasNoErrors();
        $this->get(route('backend.labor-profiles.show', $profile))->assertOk()->assertSee('BHXH bắt buộc')->assertSee('Cao đẳng')->assertSee($college->name);
        $this->get(route('backend.labor-profiles.edit', $profile))->assertOk()->assertSee($college->optionLabel());

        $log = \Illuminate\Support\Facades\DB::table('activity_log_contexts')->whereIn('log_id', \Illuminate\Support\Facades\DB::table('activity_log')
            ->where('action', 'labor_profile.updated')->where('subject_id', $profile->id)->select('id'))->get()->toJson();
        $this->assertStringContainsString('social_insurance', $log);
        $this->assertStringNotContainsString('compulsory', $log); // chỉ ghi tên trường
    }

    public function test_major_search(): void
    {
        $college = $this->major('college');
        $url     = fn (array $q) => route('backend.api.academic-majors.options', $q);
        $this->assertContains($college->id, $this->getJson($url(['q' => $college->code, 'level' => 'college']))->assertOk()->json('*.id'));
        $this->assertNotContains($college->id, $this->getJson($url(['q' => $college->code, 'level' => 'bachelor']))->json('*.id'));
        $this->assertContains($college->id, $this->getJson($url(['q' => $college->code, 'level' => 'vocational']))->json('*.id'));
        $this->assertSame([], $this->getJson($url(['q' => $college->code, 'level' => 'untrained']))->json());
    }

    public function test_demand_form_saves_and_checks_new_fields(): void
    {
        $row  = ['period_id' => $this->period->id, 'job_category_id' => JobCategory::where('code', '2152')->value('id'), 'ward_code' => '04792', 'quantity' => 10];
        $good = ['salary_min' => 12000000, 'salary_max' => 18000000, 'min_qualification_level' => 'college', 'required_skills' => 'Đọc bản vẽ', 'needed_by' => '2027-06-30'];
        $post = fn (array $data) => $this->post(route('backend.recruitment-demands.store'), [...$row, ...$data]);
        foreach ([['salary_min' => 20000000, 'salary_max' => 10000000], ['salary_min' => 12], ['needed_by' => '2026-12-31'], ['needed_by' => '30/06/2027'],
            ['min_qualification_level' => 'x'], ['required_skills' => str_repeat('a', 501)]] as $bad) {
            $post([...$good, ...$bad])->assertSessionHasErrors();
        }
        $post($good)->assertSessionHasNoErrors();
        $demand = RecruitmentDemand::where('organization_id', $this->org->id)->withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->assertSame([12000000, '2027-06-30', 'college'], [$demand->salary_min, $demand->needed_by->format('Y-m-d'), $demand->min_qualification_level->value]);

        $index = route('backend.recruitment-demands.index', ['period' => $this->period->id]);
        $this->get($index)->assertOk()->assertSee('12.000.000')->assertSee('30/06/2027');
        $this->get(route('backend.recruitment-demands.show', $demand))->assertOk()->assertSee('Từ 12.000.000')->assertSee('Đọc bản vẽ');
        $this->get(route('backend.recruitment-demands.edit', $demand))->assertOk()->assertSee('value="2027-06-30"', false);
        $this->put(route('backend.recruitment-demands.update', $demand), ['quantity' => 10, ...$good, 'salary_max' => 19000000, 'required_skills' => ''])->assertSessionHasNoErrors();
        $fresh = RecruitmentDemand::withoutTenant()->find($demand->id);
        $this->assertSame([19000000, null], [$fresh->salary_max, $fresh->required_skills]);

        // Đã xác nhận thì yêu cầu cũng bị khóa, không riêng số lượng; sửa lương cũng tính là người sửa.
        $this->assertSame($this->staff->id, $fresh->entered_by);
        $fresh->confirm(User::where('email', 'regulator@demo.test')->firstOrFail());
        $this->put(route('backend.recruitment-demands.update', $demand), ['quantity' => 10, 'salary_min' => 13000000])->assertSessionHasErrors();
        $this->get(route('backend.recruitment-demands.edit', $demand))->assertRedirect(route('backend.recruitment-demands.show', $demand));
    }

    public function test_job_hints_and_competencies_come_from_existing_modules(): void
    {
        $job  = JobCategory::where('code', '2152')->firstOrFail();
        $hint = fn (string $id) => $this->getJson(route('backend.recruitment-demands.hints', ['job' => $id]))->assertOk()->json();
        $this->assertSame('bachelor', $hint($job->id)['qualification']);
        $this->assertNotEmpty($hint($job->id)['tasks']);
        $this->assertSame('elementary', $hint(JobCategory::where('code', '7511')->value('id'))['qualification']);
        $this->assertNull($hint(JobCategory::where('level_depth', 4)->where('code', 'like', '1%')->value('id'))['qualification']);
        $child = JobCategory::where('level_depth', 5)->where('parent_id', $job->id)->first();
        $child && $this->assertNotEmpty($hint($child->id)['tasks']); // nghề cấp 5 dùng hồ sơ của nghề cấp 4

        // Hồ sơ vị trí chung của nghề quy định năng lực và mức tối thiểu.
        [$a, $b] = Competency::whereNull('owner_org_id')->orderBy('code')->limit(2)->get()->all();
        $profile = RoleProfile::whereHas('jobPosition', fn ($q) => $q->where('job_category_id', $job->id)->whereNull('organization_id'))->firstOrFail();
        $profile->competencies()->create(['competency_id' => $a->id, 'competency_label' => $a->name, 'min_level' => 2, 'target_level' => 3, 'is_mandatory' => true]);
        $this->assertContains(['id' => $a->id, 'min_level' => 2], $hint($job->id)['competencies']);

        $row = ['period_id' => $this->period->id, 'job_category_id' => $job->id, 'ward_code' => '04792', 'quantity' => 3];
        $foreign = Competency::create(['domain_id' => $a->domain_id, 'code' => 'TEST-X', 'name' => 'X', 'owner_org_id' => Organization::where('id', '!=', $this->org->id)->value('id')]);
        $this->post(route('backend.recruitment-demands.store'), [...$row, 'competency_ids' => [$foreign->id]])->assertSessionHasErrors();
        $this->assertSame(0, RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->count());
        $this->post(route('backend.recruitment-demands.store'), [...$row, 'competency_ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $demand = RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->assertEqualsCanonicalizing([[$a->id, 2], [$b->id, null]], $demand->competencies()->get()->map(fn ($c) => [$c->id, $c->pivot->min_level])->all());
        $this->get(route('backend.recruitment-demands.show', $demand))->assertOk()->assertSee($a->name)->assertSee('Từ mức 2');

        // Chỉ đổi năng lực cũng tính là sửa; xác nhận rồi thì khóa.
        $url = route('backend.recruitment-demands.update', $demand);
        RecruitmentDemand::withoutTenant()->whereKey($demand->id)->update(['entered_by' => null]);
        $this->put($url, ['quantity' => 3])->assertSessionHasNoErrors();
        $this->assertSame(2, $demand->competencies()->count());
        $this->put($url, ['quantity' => 3, 'has_competencies' => 1, 'competency_ids' => [$b->id]])->assertSessionHasNoErrors();
        $fresh = RecruitmentDemand::withoutTenant()->find($demand->id);
        $this->assertSame([1, $this->staff->id], [$fresh->competencies()->count(), $fresh->entered_by]);
        $fresh->confirm(User::where('email', 'regulator@demo.test')->firstOrFail());
        $this->put($url, ['quantity' => 3, 'has_competencies' => 1])->assertSessionHasErrors();
        $this->assertSame(1, $fresh->competencies()->count());
    }

    public function test_csv_templates_match_importers_and_import_cleanly(): void
    {
        $read   = fn (string $name) => file_get_contents(base_path("docs/mau-nap-csv/{$name}.csv"));
        $header = fn (string $csv) => explode(',', trim(substr(strtok($csv, "\n"), 3)));
        [$labor, $demand] = [$read('ho-so-lao-dong'), $read('nhu-cau-tuyen-dung')];
        $this->assertSame([...LaborProfileImporter::COLUMNS, ...LaborProfileImporter::OPTIONAL], $header($labor));
        $this->assertSame([...RecruitmentDemandImporter::COLUMNS, ...RecruitmentDemandImporter::OPTIONAL], $header($demand));

        array_map($this->person(...), ['999900000001', '999900000002']);
        \Illuminate\Support\Facades\DB::table('organizations')->where('id', $this->org->id)->update(['tax_code' => '9999999999']);
        $this->assertSame([2, 0, 0, 0], $this->import($labor, true));
        $this->assertSame([2, 0, 0, 0], $this->import($demand, false));
        // Thêm dòng trống để file khác checksum: nội dung không đổi thì tính là trùng.
        $this->assertSame([0, 0, 2, 0], $this->import($labor . "\n", true));
        $this->assertSame([0, 0, 2, 0], $this->import($demand . "\n", false));
    }

    public function test_csv_rules_for_new_columns(): void
    {
        foreach ([1, 2, 3, 4, 5] as $i) {
            $this->person("99994444000{$i}");
        }
        $head  = implode(',', array_diff([...LaborProfileImporter::COLUMNS, ...LaborProfileImporter::OPTIONAL], ['province_code', 'gender', 'trade_experience_years', 'is_skilled_uncertified'])) . "\n"; // file cũ chưa có cột tỉnh, giới tính, tay nghề vẫn nạp được
        $major = $this->major('college')->code;
        $this->assertSame([1, 0, 0, 4], $this->import($head . implode("\n", [
            "999944440001,,employed,,,,,,college,{$major},basic,compulsory,1,college,{$major}",
            "999944440002,,,,,,,,,{$major},,,,,",         // có mã ngành, thiếu trình độ
            '999944440003,,,,,,,,college,0000000,,,,,',   // mã ngành không có
            "999944440004,,,,,,,,,,,,1,,{$major}",        // thiếu trình độ muốn học
            '999944440005,,unemployed,,,,,,,,,compulsory,,,',
        ]), true));
        // Đổi trình độ, thôi việc, hết nhu cầu học: các trường phụ thuộc tự xóa.
        $this->assertSame([0, 1, 0, 0], $this->import($head . '999944440001,,unemployed,,,,,,bachelor,,,,0,,', true));
        $p = LaborProfile::where('period_id', $this->period->id)->sole();
        $this->assertSame([null, null, null, 'basic'], [$p->academic_major_id, $p->social_insurance, $p->training_major_id, $p->digital_skill_level->value]);

        \Illuminate\Support\Facades\DB::table('organizations')->where('id', $this->org->id)->update(['tax_code' => '9999999999']);
        $head = "tax_code,job_category_code,ward_code,quantity,salary_min,needed_by\n";
        $this->assertSame([1, 0, 0, 2], $this->import($head . "9999999999,2152,04792,10,12000000,2027-06-30\n9999999999,2152,04795,10,12tr,\n9999999999,2152,04795,10,,2027-13-01", false));
        $this->assertSame([0, 1, 0, 0], $this->import($head . '9999999999,2152,04792,10,13000000,', false));
        $d = RecruitmentDemand::withoutTenant()->where('period_id', $this->period->id)->sole();
        $this->assertSame([13000000, '2027-06-30'], [$d->salary_min, $d->needed_by->format('Y-m-d')]); // ô trống giữ nguyên

        $code = Competency::whereNull('owner_org_id')->orderBy('code')->value('code');
        $head = "tax_code,job_category_code,ward_code,quantity,competency_codes\n";
        $this->assertSame([0, 1, 0, 1], $this->import($head . "9999999999,2152,04792,10,{$code}\n9999999999,2152,04795,10,KHONG-CO", false));
        $this->assertSame([0, 0, 1, 0], $this->import($head . "9999999999,2152,04792,10,{$code};{$code}", false));
        $this->assertSame([$code], $d->competencies()->pluck('code')->all());

        // Có ghi tỉnh thì phải khớp với xã; để trống thì thôi.
        $head = "tax_code,job_category_code,ward_code,quantity,province_code\n";
        $this->assertSame([1, 0, 0, 1], $this->import($head . "9999999999,2152,04795,10,01\n9999999999,2511,04795,10,25", false));

        $this->expectException(DomainException::class); // gõ sai tên cột thì từ chối cả file
        $this->import("tax_code,job_category_code,ward_code,quantity,luong\n9999999999,2152,04792,10,1", false);
    }
}

<?php

namespace Database\Seeders;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EducationLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\LaborProfileStatus;
use App\Enums\DataSourceType;
use App\Enums\QualificationLevel;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SocialInsurance;
use App\Models\AcademicMajor;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\TrainingEquipment;
use App\Models\TrainingOffering;
use App\Models\User;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;

/** 300 người lao động, nhu cầu tuyển dụng và dữ liệu đào tạo giả lập trong một kỳ nháp, cùng một tổ chức demo. Chạy lại không sinh thêm. */
class LaborMockSeeder extends Seeder
{
    private const PEOPLE = 300;

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('Không nạp dữ liệu giả lập vào môi trường production.');
        }

        DB::transaction(function () {
            $period = ReportingPeriod::firstOrCreate(
                ['code' => 'MOCK-2027'],
                ['name' => 'Kỳ giả lập 2027 (dữ liệu thử nghiệm)', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'],
            );

            $period->refresh();
            $source = DataSource::firstOrCreate(['code' => 'MOCK'], ['name' => 'Dữ liệu giả lập để thử nghiệm', 'source_type' => DataSourceType::Mock]);
            $organization = $this->organization();
            // Lệnh nạp file tra tổ chức theo mã số thuế; đây là mã giả.
            $organization->tax_code ?? $organization->update(['tax_code' => '9999999999']);

            if ($period->status !== ReportingPeriodStatus::Draft) {
                return; // kỳ giả lập đã được gửi duyệt hoặc chốt trong lúc thử
            }
            [$jobs, $wards] = [$this->jobs(), $this->wards()];
            $levels = QualificationLevel::cases();
            $confirmer = User::where('email', 'regulator@demo.test')->first();
            $majors = AcademicMajor::where('major_level', AcademicMajor::ASSIGNABLE_LEVEL)->where('is_active', true)->orderByDesc('code')->pluck('id', 'education_level');

            foreach (range(1, self::PEOPLE) as $i) {
                $number = RealDataGate::SYNTHETIC_PREFIX . sprintf('%08d', $i);
                $person = PersonIdentifier::findPersonByValue($number);

                if ($person === null) {
                    $person = Person::create(['full_name' => sprintf('Người giả lập %03d', $i)])->markSynthetic();
                    $this->consent($person);
                    PersonIdentifier::register($person, $number);
                } elseif (! $person->allows(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)) {
                    $this->consent($person);
                }

                // Trùng luật với hồ sơ đã có: 1 trong 12 người chưa hỏi giới tính, để còn hồ sơ thiếu thông tin mà thử.
                $person->update(['gender' => $i % 12 === 0 ? null : ($i % 2 ? Gender::Male : Gender::Female)]);
                $employment = match (true) {
                    $i % 5 === 0 => EmploymentStatus::Unemployed,
                    $i % 7 === 0 => EmploymentStatus::Inactive,
                    default      => EmploymentStatus::Employed,
                };

                $level = $levels[$i % count($levels)];
                $wants = $i % 4 === 0;
                $profile = LaborProfile::updateOrCreate(['person_id' => $person->id, 'period_id' => $period->id], [
                    'birth_year'             => 1965 + $i % 40,
                    'is_disabled'            => $i % 15 === 0,
                    'ethnicity_code'         => $i % 3 === 0 ? 'MOCK-B' : 'MOCK-A',
                    'employment_status'      => $employment,
                    'formality'              => $employment === EmploymentStatus::Employed
                        ? ($i % 2 ? EmploymentFormality::Formal : EmploymentFormality::Informal) : null,
                    'job_category_id'        => $employment === EmploymentStatus::Inactive ? null : $jobs[$i % 11 % 4],
                    'ward_code'              => $wards[$i % 13 % 5],
                    'is_grassroots_official' => $i % 12 === 0,
                    'source_id'              => $source->id,
                    'qualification_level'    => $level,
                    'academic_major_id'      => $level->educationLevel() ? $majors[$level->value] : null,
                    'digital_skill_level'    => DigitalSkillLevel::cases()[$i % 10 < 3 ? 0 : ($i % 10 < 8 ? 1 : 2)],
                    'social_insurance'       => match (true) {
                        $employment !== EmploymentStatus::Employed => $i % 4 ? SocialInsurance::None : SocialInsurance::Voluntary,
                        $i % 2 === 1                               => SocialInsurance::Compulsory,
                        default                                    => $i % 3 ? SocialInsurance::None : SocialInsurance::Voluntary,
                    },
                    'wants_training'         => $wants,
                    'training_major_id'      => $wants ? $majors[EducationLevel::vocational()[$i / 4 % 4]->value] : null,
                    'trade_experience_years' => $i % 8,
                    'is_skilled_uncertified' => $level->educationLevel() ? null : $i % 2 === 0,
                ]);
                // 9 trong 10 hồ sơ đã được xác nhận, phần còn lại để thử màn hình xác nhận.
                $confirmer && $i % 10 !== 0 && $profile->status === LaborProfileStatus::Pending && $profile->confirm($confirmer);
            }

            $this->demands($organization, $period, $source);
            $this->training($organization, $period, $source, $majors->all());
        });
    }

    private function organization(): Organization
    {
        return Organization::where('slug', 'demo')->firstOrFail();
    }

    /** Nghề cấp 4 đầu tiên của 4 nhóm nghề khác nhau, để cung và cầu giả lập khớp cùng một bộ nghề. */
    private function jobs(): array
    {
        return array_map(fn ($prefix) => JobCategory::where('level_depth', 4)->where('code', 'like', "{$prefix}%")->orderBy('code')->firstOrFail()->id,
            ['25', '52', '75', '81']);
    }

    private function wards(): array
    {
        return Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)
            ->orderBy('ward_code')->limit(5)->pluck('ward_code')->all();
    }

    private function demands(Organization $organization, ReportingPeriod $period, DataSource $source): void
    {
        [$jobs, $wards] = [$this->jobs(), $this->wards()];
        $mine = RecruitmentDemand::withoutTenant()->where('period_id', $period->id)->where('data_source_id', $source->id);
        $reviewer = User::where('email', 'regulator@demo.test')->first();
        // Bỏ dòng giả lập của bộ nghề cũ; dòng có gắn năng lực là của các vị trí thí điểm (sample:pilot-positions).
        (clone $mine)->whereNotIn('job_category_id', $jobs)->whereDoesntHave('competencies')->get()->each->delete();

        foreach ($jobs as $j => $job) {
            foreach ($wards as $w => $ward) {
                $demand = RecruitmentDemand::withoutTenant()->firstOrCreate(
                    ['organization_id' => $organization->id, 'job_category_id' => $job, 'ward_code' => $ward, 'period_id' => $period->id],
                    ['quantity' => 2 + $j + $w, 'data_source_id' => $source->id],
                );
                // Dòng đã có người xác nhận hoặc sửa tay thì để nguyên.
                if ($demand->status === RecruitmentDemandStatus::Planned && $demand->data_source_id === $source->id) {
                    $demand->update([
                        'salary_min' => (7 + $j) * 1_000_000, 'salary_max' => (10 + $j + $w) * 1_000_000, 'required_skills' => 'Kỹ năng giả lập',
                        'min_qualification_level' => [QualificationLevel::Bachelor, QualificationLevel::Untrained, QualificationLevel::Elementary, QualificationLevel::Intermediate][$j],
                        'needed_by' => $period->starts_on->copy()->addMonths(2 + $w),
                    ]);
                    // Ba xã đầu coi như đã được thẩm định, để bảng so với đào tạo có số.
                    $w < 3 && $reviewer && $demand->confirm($reviewer);
                }
            }
        }
    }

    /**
     * Mỗi nghề đang có nhu cầu tuyển có một ngành đào tạo ra; thêm các ngành mà người lao động giả lập muốn học.
     *
     * @param  array<string, string>  $majors  trình độ => ngành dùng cho hồ sơ lao động
     */
    private function training(Organization $organization, ReportingPeriod $period, DataSource $source, array $majors): void
    {
        $keys  = ['organization_id' => $organization->id, 'period_id' => $period->id];
        $major = fn (string $code, EducationLevel $level) => AcademicMajor::where('code', $code)->where('education_level', $level)->firstOrFail()->id;
        $jobs  = $this->jobs();
        // Các ngành đã gắn nghề coi như đã được Sở xác nhận, để bảng so với nhu cầu có số.
        $reviewer = User::where('email', 'regulator@demo.test')->first();

        // Dòng đã có thì để nguyên, vì có thể người thử đã sửa tay.
        foreach ([
            [$it = $major('7480104', EducationLevel::Bachelor), $jobs[0], 25, 18],
            [$major('3401011', EducationLevel::Elementary), $jobs[1], 20, 15],
            [$food = $major('540131', EducationLevel::Intermediate), $jobs[2], 30, 20],
            [$mining = $major('511004', EducationLevel::College), $jobs[3], 15, 8],
            ...array_map(fn (EducationLevel $level) => [$majors[$level->value], null, 40, 30], EducationLevel::vocational()),
        ] as [$majorId, $job, $quota, $graduates]) {
            $offering = TrainingOffering::withoutTenant()->firstOrCreate([...$keys, 'academic_major_id' => $majorId], [
                'job_category_id' => $job, 'enrollment_quota' => $quota, 'graduates' => $graduates, 'data_source_id' => $source->id,
            ]);
            $offering->wasRecentlyCreated && $job && $reviewer && $offering->confirm($reviewer);
        }
        foreach ([
            ['Máy tính thực hành (giả lập)', $it, 40, 35], ['Máy xay thịt công nghiệp (giả lập)', $food, 6, 5],
            ['Máy khoan đá (giả lập)', $mining, 4, 2], ['Máy chiếu (giả lập)', null, 10, null],
        ] as [$name, $majorId, $quantity, $usable]) {
            TrainingEquipment::withoutTenant()->firstOrCreate([...$keys, 'name' => $name], [
                'academic_major_id' => $majorId, 'quantity' => $quantity, 'usable_quantity' => $usable, 'data_source_id' => $source->id,
            ]);
        }
    }

    private function consent(Person $person): void
    {
        Consent::grant(
            $person, $this->organization(), ConsentPurpose::LaborStatistics,
            DataCategory::cases(), 'mock-v1', 'PHIEU-GIA-LAP',
        );
    }
}

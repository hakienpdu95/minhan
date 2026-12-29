<?php

namespace Database\Seeders;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\DataSourceType;
use App\Enums\ReportingPeriodStatus;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\RoleProfile\Models\JobCategory;

/** 300 người lao động và nhu cầu tuyển dụng giả lập trong một kỳ nháp, cùng một tổ chức demo. Chạy lại không sinh thêm. */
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

            foreach (range(1, self::PEOPLE) as $i) {
                $number = RealDataGate::SYNTHETIC_PREFIX . sprintf('%08d', $i);
                $person = PersonIdentifier::findPersonByValue($number);

                if ($person === null) {
                    $person = Person::create(['full_name' => sprintf('Người giả lập %03d', $i)]);
                    $this->consent($person);
                    PersonIdentifier::register($person, $number);
                } elseif (! $person->allows(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics)) {
                    $this->consent($person);
                }

                $employment = match (true) {
                    $i % 5 === 0 => EmploymentStatus::Unemployed,
                    $i % 7 === 0 => EmploymentStatus::Inactive,
                    default      => EmploymentStatus::Employed,
                };

                LaborProfile::updateOrCreate(['person_id' => $person->id, 'period_id' => $period->id], [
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
                ]);
            }

            $this->demands($organization, $period, $source);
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
        // Bỏ dòng giả lập của bộ nghề cũ.
        (clone $mine)->whereNotIn('job_category_id', $jobs)->get()->each->delete();

        foreach ($jobs as $j => $job) {
            foreach ($wards as $w => $ward) {
                RecruitmentDemand::withoutTenant()->firstOrCreate(
                    ['organization_id' => $organization->id, 'job_category_id' => $job, 'ward_code' => $ward, 'period_id' => $period->id],
                    ['quantity' => 2 + $j + $w, 'data_source_id' => $source->id],
                );
            }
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

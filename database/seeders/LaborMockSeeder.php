<?php

namespace Database\Seeders;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Models\Consent;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** 30 người lao động giả lập trong một kỳ nháp để thử luồng duyệt và chặn trùng. Chạy lại không sinh thêm. */
class LaborMockSeeder extends Seeder
{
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

            foreach (range(1, 30) as $i) {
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
                    $i % 10 === 0 => EmploymentStatus::Unemployed,
                    $i % 7 === 0  => EmploymentStatus::Inactive,
                    default       => EmploymentStatus::Employed,
                };

                LaborProfile::firstOrCreate(['person_id' => $person->id, 'period_id' => $period->id], [
                    'birth_year'             => 1965 + $i,
                    'is_disabled'            => $i % 15 === 0,
                    'ethnicity_code'         => $i % 3 === 0 ? 'MOCK-B' : 'MOCK-A',
                    'employment_status'      => $employment,
                    'formality'              => $employment === EmploymentStatus::Employed
                        ? ($i % 2 ? EmploymentFormality::Formal : EmploymentFormality::Informal) : null,
                    'is_grassroots_official' => $i % 12 === 0,
                ]);
            }
        });
    }

    private function consent(Person $person): void
    {
        Consent::grant(
            $person, Organization::where('is_system', true)->firstOrFail(), ConsentPurpose::LaborStatistics,
            DataCategory::cases(), 'mock-v1', 'PHIEU-GIA-LAP',
        );
    }
}

<?php

namespace App\Console\Commands;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Enums\DigitalSkillLevel;
use App\Enums\EmploymentFormality;
use App\Enums\EmploymentStatus;
use App\Enums\Gender;
use App\Enums\RecruitmentDemandStatus;
use App\Enums\ReportingPeriodStatus;
use App\Enums\SocialInsurance;
use App\Models\Consent;
use App\Models\DataSource;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\RecruitmentDemand;
use App\Models\User;
use App\Models\ReportingPeriod;
use App\Models\Ward;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;

/**
 * 8 vị trí việc làm thí điểm gắn bộ chuẩn của khung nháp PT-KNL, kèm nhu cầu tuyển dụng và người lao động giả lập. Chỉ dev/test.
 *
 * Tất cả là dữ liệu mẫu để Sở thay: thuộc tổ chức demo, mã MAU-, hồ sơ vị trí ở dạng nháp, nhu cầu và hồ sơ lao động mang
 * nguồn MOCK, số định danh giả lập bắt đầu bằng 99998, phiếu đồng ý PHIEU-MAU-THI-DIEM.
 * Chạy lại không ghi đè dòng đã có; muốn nạp lại theo file thì --remove rồi chạy lại.
 */
class SeedPilotPositions extends Command
{
    public const CODE_PREFIX = 'MAU-';

    private const FILE = 'datafiles/pilot_positions.json';

    private const NOTE = 'Dữ liệu mẫu, chờ Sở thay thế.';

    public const PROOF = 'PHIEU-MAU-THI-DIEM';

    /** Dữ liệu của phân hệ khác gắn với một người. Nhiều bảng xóa dây chuyền hoặc không có khóa ngoại, nên phải tự kiểm tra trước khi gỡ. */
    private const PERSON_LINKS = [
        'memberships' => ['person_id'], 'twin_state_nodes' => ['person_id'], 'gap_analyses' => ['person_id'],
        'evidences' => ['person_id'], 'evidence_mappings' => ['person_id'], 'evidence_sources' => ['provider_person_id'], 'evidence_verifications' => ['verifier_person_id'],
        'evidence_clarification_requests' => ['requester_id'], 'evidence_clarification_replies' => ['sender_id'],
        'appraisal_assignments' => ['subject_person_id', 'assessor_person_id'],
    ];

    private const WARDS = 3;

    protected $signature = 'sample:pilot-positions {--remove : Gỡ toàn bộ dữ liệu mẫu này}';

    protected $description = 'Nạp hoặc gỡ 8 vị trí thí điểm và nhu cầu, lao động giả lập gắn khung PT-KNL';

    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Không nạp dữ liệu mẫu vào môi trường production.');

            return self::FAILURE;
        }

        try {
            return DB::transaction(fn () => $this->option('remove') ? $this->remove() : $this->seed());
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function seed(): int
    {
        $rows         = $this->rows();
        $organization = $this->organization();
        $period       = $this->period();
        $source       = DataSource::where('code', 'MOCK')->firstOrFail();
        $jobs         = JobCategory::whereIn('level_depth', JobCategory::ASSIGNABLE_LEVELS)->whereIn('code', $rows->pluck('job_category_code'))->pluck('id', 'code');
        $standards    = $this->standards();
        $wards        = Ward::where('province_code', config('reporting.province_code'))->where('is_active', true)->orderBy('ward_code')->limit(self::WARDS)->pluck('ward_code');

        $next = 0;
        foreach ($rows as $row) {
            $job  = $jobs[$row['job_category_code']] ?? throw new DomainException("Không có nghề {$row['job_category_code']} trong danh mục.");
            $need = collect($row['competencies'])->mapWithKeys(fn ($c) => [
                ($standards[$c['code']] ?? throw new DomainException("Bộ chuẩn {$c['code']} không có trong khung " . ImportCompetencyStandards::FRAMEWORK . '.'))->id => $c,
            ]);

            $position = JobPosition::withTrashed()->firstOrCreate(['organization_id' => $organization->id, 'code' => $row['code']], [
                'job_category_id' => $job, 'name' => "{$row['name']} (dữ liệu mẫu)", 'sector_type' => 'private_sector', 'status' => JobPositionStatus::Active,
            ]);
            if ($position->wasRecentlyCreated) {
                $profile = $position->roleProfiles()->create([
                    'organization_id' => $organization->id, 'framework_code' => ImportCompetencyStandards::FRAMEWORK, 'status' => RoleProfileStatus::Draft, 'responsibility_scope' => self::NOTE,
                ]);
                foreach ($need as $id => $c) {
                    $profile->competencies()->create([
                        'competency_id' => $id, 'competency_label' => "{$c['code']} – {$standards[$c['code']]->name}",
                        'min_level' => $c['min_level'], 'target_level' => $c['target_level'], 'is_mandatory' => $c['is_mandatory'],
                    ]);
                }
            }

            foreach ($wards as $i => $ward) {
                $demand = RecruitmentDemand::withoutTenant()->firstOrCreate(
                    ['organization_id' => $organization->id, 'job_category_id' => $job, 'ward_code' => $ward, 'period_id' => $period->id],
                    [...$row['demand'], 'quantity' => $row['demand']['quantity'] + $i, 'required_skills' => self::NOTE, 'data_source_id' => $source->id],
                );
                // Ghi thẳng vì bộ chuẩn còn nháp: lối nhập trên web và CSV chỉ nhận năng lực đang hiệu lực.
                $demand->wasRecentlyCreated && $demand->competencies()->sync($need->map(fn ($c) => ['min_level' => $c['min_level']])->all());
            }

            foreach ($row['supply'] as $status => $count) {
                for ($i = 0; $i < $count; $i++) {
                    $this->worker(++$next, EmploymentStatus::from($status), $organization, [
                        'period_id' => $period->id, 'source_id' => $source->id, 'job_category_id' => $job, 'ward_code' => $wards[$i % self::WARDS],
                        'qualification_level' => $row['demand']['min_qualification_level'],
                    ]);
                }
            }
        }

        $this->info("✓ {$rows->count()} vị trí mẫu, {$this->demands($organization, $period)->count()} nhu cầu và {$this->workers()->count()} người lao động giả lập trong kỳ {$period->code}.");

        return self::SUCCESS;
    }

    /** Người đã có thì để nguyên, kể cả khi đã rút đồng ý hoặc sửa hồ sơ. */
    private function worker(int $number, EmploymentStatus $status, Organization $organization, array $attributes): void
    {
        $id = RealDataGate::SYNTHETIC_PREFIX . '8' . sprintf('%07d', $number);
        if (PersonIdentifier::findPersonByValue($id) !== null) {
            return;
        }
        $employed = $status === EmploymentStatus::Employed;
        $person   = Person::create(['full_name' => sprintf('Người mẫu thí điểm %03d', $number)])->markSynthetic();
        Consent::grant($person, $organization, ConsentPurpose::LaborStatistics, [DataCategory::NationalId, DataCategory::LaborProfile], 'mock-v1', self::PROOF);
        PersonIdentifier::register($person, $id);
        $person->update(['gender' => $number % 2 ? Gender::Male : Gender::Female]);
        $profile = LaborProfile::create([
            'person_id' => $person->id, 'employment_status' => $status, 'birth_year' => 1975 + $number % 30, 'digital_skill_level' => DigitalSkillLevel::cases()[$number % 3],
            'formality' => $employed ? EmploymentFormality::Formal : null, 'social_insurance' => $employed ? SocialInsurance::Compulsory : SocialInsurance::None,
            'wants_training' => false, 'trade_experience_years' => $number % 6, 'is_skilled_uncertified' => $number % 3 === 0, ...$attributes,
        ]);
        $confirmer = User::where('email', 'regulator@demo.test')->first();
        $confirmer && $profile->confirm($confirmer);
    }

    private function workers(): Builder
    {
        return Person::whereHas('consents', fn ($q) => $q->where('proof_reference', self::PROOF))->whereHas('identifiers', fn ($q) => $q->where('is_synthetic', true));
    }

    private function removeWorkers(ReportingPeriod $period): int
    {
        $people = $this->workers()->get();
        $used   = $people->contains(fn (Person $person) => $person->user_id !== null);
        foreach (self::PERSON_LINKS as $table => $columns) {
            foreach ($columns as $column) {
                $used = $used || DB::table($table)->whereIn($column, $people->modelKeys())->exists();
            }
        }
        $used && throw new DomainException('Có người lao động mẫu đang được dùng ở phân hệ khác, chưa gỡ gì.');

        try {
            foreach ($people as $person) {
                $person->laborProfiles()->where('period_id', $period->id)->get()->each->delete();
                $person->consents()->where('proof_reference', self::PROOF)->delete();
                $person->identifiers()->delete();
                $person->forceDelete();
            }
        } catch (QueryException) {
            // Khóa ngoại chặn xóa.
            throw new DomainException('Có người lao động mẫu đã có hồ sơ ở kỳ khác hoặc phiếu đồng ý khác, chưa gỡ gì.');
        }

        return $people->count();
    }

    private function remove(): int
    {
        $organization = $this->organization();
        $positions    = JobPosition::withTrashed()->where('organization_id', $organization->id)->where('code', 'like', self::CODE_PREFIX . '%')->get();
        $profiles     = RoleProfile::withTrashed()->whereIn('job_position_id', $positions->modelKeys())->pluck('id');

        // Các bảng này không có khóa ngoại chặn xóa, nên phải tự kiểm tra để không làm mất liên kết của người dùng.
        foreach ([
            'appraisal_assignments' => ['role_profile_id', $profiles], 'gap_analyses' => ['role_profile_id', $profiles],
            'memberships' => ['position_id', $positions->modelKeys()], 'candidates' => ['role_profile_id', $profiles],
        ] as $table => [$column, $ids]) {
            if (DB::table($table)->whereIn($column, $ids)->exists()) {
                throw new DomainException("Vị trí mẫu đang được dùng ở bảng {$table}, chưa gỡ gì.");
            }
        }

        $period  = $this->period();
        $demands = $this->demands($organization, $period);
        if ((clone $demands)->where('status', '!=', RecruitmentDemandStatus::Planned)->exists()) {
            throw new DomainException('Có nhu cầu mẫu đã được xác nhận hoặc hủy. Chạy sample:training-exchange --remove hoặc đưa về dự kiến, rồi gỡ lại.');
        }
        $people = $this->removeWorkers($period);
        $count  = $demands->get()->each->delete()->count();
        RoleProfile::withTrashed()->whereIn('id', $profiles)->get()->each->forceDelete();
        $positions->each->forceDelete();
        $this->info("✓ Đã gỡ {$positions->count()} vị trí mẫu, {$count} nhu cầu và {$people} người lao động giả lập.");

        return self::SUCCESS;
    }

    /** Nhu cầu mẫu còn nguyên nguồn giả lập; dòng người dùng đã sửa mang nguồn khác nên không tính. */
    private function demands(Organization $organization, ReportingPeriod $period): Builder
    {
        return RecruitmentDemand::withoutTenant()->where('organization_id', $organization->id)->where('period_id', $period->id)
            ->whereHas('dataSource', fn ($q) => $q->where('code', 'MOCK'))->whereHas('competencies')
            ->whereHas('jobCategory', fn ($q) => $q->whereIn('code', $this->rows()->pluck('job_category_code')));
    }

    private function rows(): Collection
    {
        return collect(json_decode(file_get_contents(base_path(self::FILE)), true, flags: JSON_THROW_ON_ERROR));
    }

    /** @return Collection<string, Competency> mã => bộ chuẩn */
    private function standards(): Collection
    {
        $framework = CompetencyFramework::where('code', ImportCompetencyStandards::FRAMEWORK)->latest('created_at')->first()
            ?? throw new DomainException('Chưa có khung ' . ImportCompetencyStandards::FRAMEWORK . '. Chạy import:competency-standards trước.');

        return Competency::whereHas('versions.frameworkCompetencies', fn ($q) => $q->where('framework_version_id', $framework->id))->get()->keyBy('code');
    }

    private function organization(): Organization
    {
        return Organization::where('slug', 'demo')->first() ?? throw new DomainException('Chưa có tổ chức demo.');
    }

    private function period(): ReportingPeriod
    {
        $period = ReportingPeriod::where('code', 'MOCK-2027')->first() ?? throw new DomainException('Chưa có kỳ giả lập. Chạy LaborMockSeeder trước.');
        $period->status === ReportingPeriodStatus::Draft || throw new DomainException("Kỳ {$period->code} không còn là bản nháp, không sửa số liệu.");

        return $period;
    }
}

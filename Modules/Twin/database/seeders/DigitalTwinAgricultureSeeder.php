<?php

namespace Modules\Twin\Database\Seeders;

use App\Enums\ConsentPurpose;
use App\Enums\OrganizationType;
use App\Enums\RoleEnum;
use App\Models\Consent;
use App\Models\Person;
use App\Models\User;
use App\Shared\Tenancy\Enums\OrganizationStatus;
use App\Shared\Tenancy\Models\Organization;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Appraisal\Actions\CompleteAppraisalFormAction;
use Modules\Appraisal\Actions\StoreAppraisalAssignmentAction;
use Modules\Appraisal\Actions\StoreAppraisalCriterionResultAction;
use Modules\Appraisal\Actions\SubmitAppraisalFormAction;
use Modules\Appraisal\Data\StoreAppraisalAssignmentData;
use Modules\Appraisal\Data\StoreAppraisalCriterionResultData;
use Modules\Appraisal\Enums\AppraisalCycleStatus;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Organization\Services\MembershipSyncService;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\Evidence\Enums\EvidenceCriterionMappingSource;
use Modules\Evidence\Enums\EvidenceCriterionMappingStatus;
use Modules\Evidence\Enums\EvidenceIntakeStatus;
use Modules\Evidence\Enums\EvidenceSourceCategory;
use Modules\Evidence\Enums\EvidenceVerificationMethod;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Models\EvidenceCriterionMapping;
use Modules\Evidence\Models\EvidenceSource;
use Modules\Organization\Enums\MemberRole;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;
use Modules\Twin\Models\TwinStateNode;

class DigitalTwinAgricultureSeeder extends Seeder
{
    private const SLUG = 'cong-ty-nong-san-sach-agroviet';
    private const USER_A_EMAIL = 'nguyenvana@agroviet.test';
    private const USER_B_EMAIL = 'tranthib@agroviet.test';
    private const USER_C_EMAIL = 'levanc@agroviet.test';

    public function run(): void
    {
        DemoData::refuseInProduction();

        if (User::where('email', self::USER_A_EMAIL)->exists()) {
            $this->consent(User::where('email', self::USER_A_EMAIL)->firstOrFail()->person, Organization::where('slug', self::SLUG)->firstOrFail());
            $this->command?->warn('Đã có dữ liệu DigitalTwinAgricultureSeeder. Bỏ qua.');

            return;
        }

        DB::transaction(function () {
            [$organization, $personA, $personB, $personC, $userA, $userB, $userC] = $this->seedIam();
            [$framework, $competency, $levels, $criteria] = $this->seedCfm($organization);
            $roleProfile = $this->seedRoleProfile($organization, $competency);
            [$mapping1, $mapping2] = $this->seedEvidence($organization, $personA, $personC, $criteria['L3']);
            $cycle = $this->seedAppraisalCycle($organization);

            $this->runAppraisalPipeline(
                $cycle, $roleProfile, $framework,
                $personA, $personB, $personC,
                $criteria, $mapping1, $mapping2,
            );

            $node = TwinStateNode::where('person_id', $personA->id)
                ->where('competency_id', $competency->id)
                ->first();

            $this->command?->info('✓ Đã seed Digital Twin Nông nghiệp: AgroViet → Nguyễn Văn A/Trần Thị B/Lê Văn C → AGRI-TRC → Appraisal (self/manager/expert) → Twin Snapshot.');
            $this->command?->line('  Snapshot hiện hành: version=' . $node->currentSnapshot->version_number
                . ' level=' . ($node->currentSnapshot->proficiencyLevel->level_code ?? 'chưa đủ dữ liệu')
                . ' score=' . $node->currentSnapshot->numeric_score
                . ' confidence=C' . $node->currentSnapshot->confidence_level
                . ' hash=' . $node->currentSnapshot->snapshot_hash);
        });
    }

    /** Người mẫu phải có phiếu đồng ý Bản sao số thì đơn vị mới xem được kết quả. Đã có phiếu, kể cả đã rút, thì để nguyên. */
    private function consent(Person $person, Organization $organization): void
    {
        $purpose = ConsentPurpose::CompetencyTwin;
        $person->consents()->where('organization_id', $organization->id)->where('purpose', $purpose)->exists()
            || Consent::grant($person, $organization, $purpose, $purpose->categories(), $purpose->policyVersion(), 'PHIEU-MAU-AGROVIET-A');
    }

    private function seedIam(): array
    {
        $organization = Organization::create([
            'name'     => 'Công ty Nông sản Sạch AgroViet',
            'status'   => OrganizationStatus::Active->value,
            'org_type' => OrganizationType::Enterprise->value,
            'slug'     => self::SLUG,
        ]);
        $organization->markSynthetic();

        $sync = app(MembershipSyncService::class);

        $userA = User::create([
            'name' => 'Nguyễn Văn A', 'email' => self::USER_A_EMAIL,
            'password' => Hash::make('password'), 'organization_id' => $organization->id,
            'email_verified_at' => now(),
        ]);
        $userB = User::create([
            'name' => 'Trần Thị B', 'email' => self::USER_B_EMAIL,
            'password' => Hash::make('password'), 'organization_id' => $organization->id,
            'email_verified_at' => now(),
        ]);
        $userC = User::create([
            'name' => 'Lê Văn C', 'email' => self::USER_C_EMAIL,
            'password' => Hash::make('password'), 'organization_id' => $organization->id,
            'email_verified_at' => now(),
        ]);

        $personA = $sync->ensurePerson($userA);
        $personB = $sync->ensurePerson($userB);
        $personC = $sync->ensurePerson($userC);

        array_map(fn ($person) => $person->markSynthetic(), [$personA, $personB, $personC]);

        $sync->join($userA, $organization, MemberRole::Member);
        $sync->join($userB, $organization, MemberRole::Manager);
        $sync->join($userC, $organization, MemberRole::Member);

        setPermissionsTeamId($organization->id);
        $userA->syncRoles([RoleEnum::Individual->value]);
        $userB->syncRoles([RoleEnum::OrgManager->value]);
        $userC->syncRoles([RoleEnum::Assessor->value]);
        setPermissionsTeamId(null);
        $this->consent($personA, $organization);

        return [$organization, $personA, $personB, $personC, $userA, $userB, $userC];
    }

    private function seedCfm(Organization $organization): array
    {
        $domain = \Modules\CompetencyFramework\Models\CompetencyDomain::create([
            'code' => 'AGRI', 'name' => 'Miền Nông nghiệp Công nghệ cao',
        ]);

        $competency = $domain->competencies()->create([
            'code' => 'AGRI-TRC', 'name' => 'Năng lực thiết lập hệ thống truy xuất nguồn gốc',
        ]);

        $competencyVersion = $competency->versions()->create([
            'version_number' => '1.0', 'name' => $competency->name, 'definition' => 'Thiết lập, vận hành hệ thống ghi chép và truy xuất nguồn gốc cho nông sản từ đồng ruộng đến người tiêu dùng.',
            'status' => 'active', 'effective_from' => now(),
        ]);

        $framework = CompetencyFramework::create([
            'organization_id' => $organization->id, 'code' => 'AGRI-01', 'name' => 'Khung năng lực Nông nghiệp Công nghệ cao',
            'version' => 'v1.0', 'status' => CompetencyFrameworkStatus::Draft->value,
            'effective_from' => now(),
            'scoring_rule_version_id' => RulesEngineDatabaseSeeder::defaultVersionId(),
        ]);

        $framework->frameworkCompetencies()->create([
            'competency_version_id' => $competencyVersion->id,
        ]);

        $levelDefs = [
            1 => ['L1', 'Ghi chép nhật ký đồng ruộng thủ công theo mẫu có sẵn khi được hướng dẫn.', 'Cần giám sát trực tiếp.'],
            2 => ['L2', 'Tự ghi chép đầy đủ nhật ký đồng ruộng cho 1 lô sản phẩm quen thuộc.', 'Cần hỗ trợ khi gặp lô sản phẩm mới.'],
            3 => ['L3', 'Có khả năng thiết lập quy trình ghi chép nhật ký đồng ruộng điện tử và cấp mã QR cho lô sản phẩm.', 'Tự chủ trong phạm vi 1 lô/khu vực canh tác.'],
            4 => ['L4', 'Vận hành hệ thống truy xuất nguồn gốc điện tử cho nhiều lô sản phẩm, xử lý được sai lệch dữ liệu.', 'Tự chủ toàn bộ khu vực canh tác được giao.'],
            5 => ['L5', 'Thiết kế quy trình truy xuất nguồn gốc chuẩn GlobalG.A.P cho cả trang trại, đào tạo lại cho nông hộ khác.', 'Chịu trách nhiệm toàn trang trại, tự quyết định quy trình chuẩn.'],
        ];

        $levels = [];
        $criteria = [];
        foreach ($levelDefs as $value => [$code, $behavior, $autonomy]) {
            $level = $competencyVersion->proficiencyLevels()->create([
                'level_value' => $value, 'level_code' => $code,
                'general_behavior' => $behavior, 'autonomy_responsibility' => $autonomy,
            ]);
            $criterion = $level->criteria()->create([
                'description' => $behavior, 'is_critical' => true, 'sort_order' => 1,
            ]);
            $levels[$code] = $level;
            $criteria[$code] = $criterion;
        }
        $framework->update(['status' => CompetencyFrameworkStatus::Active]); // sau bước này CSDL khóa nội dung

        return [$framework, $competency, $levels, $criteria];
    }

    private function seedRoleProfile(Organization $organization, $competency): RoleProfile
    {
        $jobCategory = JobCategory::where('name', 'like', '%nông nghiệp%')->first()
            ?? JobCategory::firstOrFail();

        $jobPosition = JobPosition::create([
            'organization_id' => $organization->id, 'job_category_id' => $jobCategory->id,
            'code' => 'AGRI-TRC-01', 'name' => 'Chuyên viên Truy xuất nguồn gốc Nông sản',
            'sector_type' => JobPositionSectorType::PrivateSector->value, 'status' => JobPositionStatus::Active->value,
        ]);

        $roleProfile = RoleProfile::create([
            'organization_id' => $organization->id, 'job_position_id' => $jobPosition->id, 'framework_code' => 'AGRI-01',
            'status' => RoleProfileStatus::Active->value, 'effective_from' => now(),
        ]);

        $roleProfile->competencies()->create([
            'competency_id' => $competency->id, 'competency_label' => $competency->name,
            'min_level' => 2, 'target_level' => 3, 'is_mandatory' => true,
        ]);

        return $roleProfile;
    }

    private function seedEvidence(Organization $organization, $personA, $personC, $criterionM3): array
    {
        $source1 = EvidenceSource::create([
            'source_category' => EvidenceSourceCategory::SelfDeclared->value,
            'provider_person_id' => $personA->id,
        ]);
        $evidence1 = Evidence::create([
            'person_id' => $personA->id, 'organization_id' => $organization->id, 'evidence_source_id' => $source1->id,
            'title' => 'Nhật ký đồng ruộng Lô Xoài Cát Chu tháng 7',
            'evidence_category' => EvidenceCategory::Log->value,
            'intake_status' => EvidenceIntakeStatus::FormatChecked->value, 'received_at' => now(),
        ]);

        $source2 = EvidenceSource::create([
            'source_category' => EvidenceSourceCategory::SelfDeclared->value,
            'provider_person_id' => $personA->id,
        ]);
        $evidence2 = Evidence::create([
            'person_id' => $personA->id, 'organization_id' => $organization->id, 'evidence_source_id' => $source2->id,
            'title' => 'Chứng nhận GlobalG.A.P nội bộ',
            'evidence_category' => EvidenceCategory::Certificate->value,
            'intake_status' => EvidenceIntakeStatus::FormatChecked->value, 'received_at' => now(),
        ]);

        $verifyAction = app(VerifyEvidenceAction::class);
        $verifyData = new VerifyEvidenceData(
            verification_status: EvidenceVerificationStatus::Verified->value,
            verification_method: EvidenceVerificationMethod::ManualReview->value,
        );
        $verifyAction->handle($evidence1, $personC, $personC->user, $verifyData);
        $verifyAction->handle($evidence2, $personC, $personC->user, $verifyData);

        $mapping1 = EvidenceCriterionMapping::create([
            'evidence_id' => $evidence1->id, 'criterion_id' => $criterionM3->id,
            'mapping_source' => EvidenceCriterionMappingSource::Manual->value,
            'status' => EvidenceCriterionMappingStatus::Confirmed->value,
        ]);
        $mapping2 = EvidenceCriterionMapping::create([
            'evidence_id' => $evidence2->id, 'criterion_id' => $criterionM3->id,
            'mapping_source' => EvidenceCriterionMappingSource::Manual->value,
            'status' => EvidenceCriterionMappingStatus::Confirmed->value,
        ]);

        return [$mapping1, $mapping2];
    }

    private function seedAppraisalCycle(Organization $organization): AppraisalCycle
    {
        return AppraisalCycle::create([
            'organization_id' => $organization->id,
            'name' => 'Đánh giá Năng lực Chất lượng Mùa vụ Hè Thu',
            'start_date' => now()->subDays(10), 'end_date' => now()->addDays(20),
            'status' => AppraisalCycleStatus::Active->value,
        ]);
    }

    private function runAppraisalPipeline(
        AppraisalCycle $cycle, RoleProfile $roleProfile, CompetencyFramework $framework,
        $personA, $personB, $personC, array $criteria, $mapping1, $mapping2,
    ): void {
        $assignmentAction = app(StoreAppraisalAssignmentAction::class);
        $resultAction = app(StoreAppraisalCriterionResultAction::class);
        $submitAction = app(SubmitAppraisalFormAction::class);
        $completeAction = app(CompleteAppraisalFormAction::class);
        $dueDate = now()->addDays(5)->format('Y-m-d');

        $plan = [
            ['method' => 'self', 'assessor' => $personA, 'criterion' => $criteria['L4'], 'confidence' => 2, 'mappings' => [$mapping1->id]],
            ['method' => 'manager', 'assessor' => $personB, 'criterion' => $criteria['L3'], 'confidence' => 3, 'mappings' => [$mapping1->id, $mapping2->id]],
            ['method' => 'expert', 'assessor' => $personC, 'criterion' => $criteria['L3'], 'confidence' => 3, 'mappings' => [$mapping2->id]],
        ];

        foreach ($plan as $step) {
            $assignment = $assignmentAction->handle($cycle, new StoreAppraisalAssignmentData(
                subject_person_id: $personA->id,
                assessor_person_id: $step['assessor']->id,
                role_profile_id: $roleProfile->id,
                assessment_method: $step['method'],
                framework_version_id: $framework->id,
                due_date: $dueDate,
            ));

            $resultAction->handle($assignment->form, new StoreAppraisalCriterionResultData(
                criterion_id: $step['criterion']->id,
                confidence_level: $step['confidence'],
                is_insufficient_data: false,
                assessor_notes: null,
                mapping_ids: $step['mappings'],
                justification_reason: null,
            ));

            $submitAction->handle($assignment->form->fresh());
            $completeAction->handle($assignment->form->fresh());
        }
    }
}

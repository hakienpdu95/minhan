<?php

namespace Modules\Evidence\Database\Seeders;

use App\Enums\OrganizationType;
use App\Enums\RoleEnum;
use App\Models\User;
use App\Shared\Tenancy\Enums\OrganizationStatus;
use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Assessment\Services\MembershipSyncService;
use Modules\Campaign\Enums\CampaignStatus;
use Modules\Campaign\Enums\ParticipantStatus;
use Modules\Campaign\Models\CampaignParticipant;
use Modules\Campaign\Models\CampaignTargetPosition;
use Modules\Campaign\Models\PilotCampaign;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\Organization\Enums\MemberRole;
use Modules\RoleProfile\Enums\JobPositionSectorType;
use Modules\RoleProfile\Enums\JobPositionStatus;
use Modules\RoleProfile\Enums\RoleProfileStatus;
use Modules\RoleProfile\Models\JobCategory;
use Modules\RoleProfile\Models\JobPosition;
use Modules\RoleProfile\Models\RoleProfile;
use Modules\RulesEngine\Database\Seeders\RulesEngineDatabaseSeeder;

class EVMWorkflowDemoSeeder extends Seeder
{
    private const USER_EMAIL = 'nhanvien_test@thuchocvn.com';

    public function run(): void
    {
        if (User::where('email', self::USER_EMAIL)->exists()) {
            $this->command?->warn('Đã có dữ liệu EVMWorkflowDemoSeeder. Bỏ qua.');
            return;
        }

        $organization = Organization::create([
            'name'     => 'Công ty Cổ phần Công nghệ THUCHOCVN',
            'status'   => OrganizationStatus::Active->value,
            'org_type' => OrganizationType::Enterprise->value,
        ]);

        $user = User::create([
            'name'              => 'Nhân viên Test',
            'email'             => self::USER_EMAIL,
            'password'          => Hash::make('password'),
            'organization_id'   => $organization->id,
            'email_verified_at' => now(),
        ]);

        $membershipSyncService = app(MembershipSyncService::class);
        $person = $membershipSyncService->ensurePerson($user);
        $membershipSyncService->join($user, $organization, MemberRole::Member);

        setPermissionsTeamId($organization->id);
        $user->syncRoles([RoleEnum::Individual->value]);
        setPermissionsTeamId(null);

        $domain = \Modules\CompetencyFramework\Models\CompetencyDomain::create([
            'code'       => 'AI',
            'name'       => 'Miền AI',
            'focus_area' => 'Ứng dụng trí tuệ nhân tạo trong công việc',
        ]);

        $competency = $domain->competencies()->create([
            'code'       => 'AIW-01',
            'name'       => 'Ứng dụng AI vào công việc',
            'definition' => 'Ứng dụng công cụ AI để hỗ trợ, tăng hiệu quả công việc hàng ngày.',
        ]);

        $competencyVersion = $competency->versions()->create([
            'version_number' => '1.0',
            'name'           => $competency->name,
            'definition'     => $competency->definition,
            'status'         => 'active',
            'effective_from' => now(),
        ]);

        $competencyVersion->proficiencyLevels()->create([
            'level_value'             => 3,
            'level_code'              => 'L3',
            'general_behavior'        => 'Chủ động ứng dụng AI vào công việc, tự đánh giá và điều chỉnh kết quả.',
            'autonomy_responsibility' => 'Tự chủ trong phạm vi công việc cá nhân.',
        ]);

        $framework = CompetencyFramework::create([
            'code'           => 'TECH-01',
            'name'           => 'Khung năng lực Công nghệ',
            'version'        => 'v1.0',
            'status'         => CompetencyFrameworkStatus::Active->value,
            'effective_from' => now(),
            'scoring_rule_version_id' => RulesEngineDatabaseSeeder::defaultVersionId(),
        ]);

        $framework->frameworkCompetencies()->create([
            'competency_version_id' => $competencyVersion->id,
            'is_mandatory'          => true,
        ]);

        $jobCategory = JobCategory::where('name', 'like', '%cơ sở dữ liệu%')->first()
            ?? JobCategory::firstOrFail();

        $jobPosition = JobPosition::create([
            'organization_id' => $organization->id,
            'job_category_id' => $jobCategory->id,
            'code'            => 'DA-01',
            'name'            => 'Chuyên viên Phân tích Dữ liệu',
            'sector_type'     => JobPositionSectorType::PrivateSector->value,
            'status'          => JobPositionStatus::Active->value,
        ]);

        $roleProfile = RoleProfile::create([
            'organization_id' => $organization->id,
            'job_position_id' => $jobPosition->id,
            'version'         => 'v1.0',
            'status'          => RoleProfileStatus::Active->value,
            'effective_from'  => now(),
        ]);

        $roleProfile->competencies()->create([
            'competency_id'    => $competency->id,
            'competency_label' => $competency->name,
            'min_level'        => 2,
            'target_level'     => 3,
            'is_mandatory'     => true,
        ]);

        $campaign = PilotCampaign::create([
            'organization_id' => $organization->id,
            'created_by'      => $user->id,
            'name'            => 'Chiến dịch Pilot — Đánh giá năng lực AI',
            'start_date'      => now(),
            'status'          => CampaignStatus::Active->value,
        ]);

        CampaignTargetPosition::create([
            'campaign_id'  => $campaign->id,
            'position_id'  => $jobPosition->id,
            'target_quota' => 1,
        ]);

        CampaignParticipant::create([
            'campaign_id'        => $campaign->id,
            'person_id'          => $person->id,
            'target_position_id' => $jobPosition->id,
            'status'             => ParticipantStatus::Active->value,
            'invited_at'         => now(),
            'responded_at'       => now(),
        ]);

        $this->command?->info('✓ Đã seed EVM workflow demo: THUCHOCVN → nhanvien_test (Individual, Person) → CFM (AIW-01/L3) → JobPosition/RoleProfile → PilotCampaign/Participant.');
    }
}

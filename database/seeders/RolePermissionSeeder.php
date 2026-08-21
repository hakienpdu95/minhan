<?php

namespace Database\Seeders;

use App\Enums\PermissionEnum as P;
use App\Enums\RoleEnum;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $this->createAllPermissions();
        $this->createRolesWithPermissions();

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    private function createAllPermissions(): void
    {
        foreach (P::cases() as $permission) {
            Permission::firstOrCreate([
                'name'       => $permission->value,
                'guard_name' => 'web',
            ]);
        }
    }

    private function createRolesWithPermissions(): void
    {
        foreach ($this->rolePermissionMap() as $roleName => $permissions) {
            $role = Role::firstOrCreate([
                'name'       => $roleName,
                'guard_name' => 'web',
            ]);

            $role->syncPermissions($permissions);
        }
    }

    private function rolePermissionMap(): array
    {
        return [
            RoleEnum::BusinessAdmin->value => [
                P::CEO_DASH_FULL->value,
                P::SALES_AI_VIEW->value,
                P::PROMPT_VIEW->value,
                P::AI_LOGS_VIEW->value,
                P::AI_COPILOT_USE->value,
                P::AI_COPILOT_VIEW_USAGE->value,
                P::USERS_VIEW->value,
                P::AUDIT_VIEW->value,
                P::ASSESSMENT_VIEW->value,
                P::ASSESSMENT_RESULTS->value,
                P::EXPORT_REQUEST_VIEW->value,
                P::EXPORT_REQUEST_APPROVE->value,
            ],

            RoleEnum::OrgManager->value => [
                P::CEO_DASH_FULL->value,
                P::SALES_AI_VIEW->value,
                P::PROMPT_VIEW->value,
                P::AI_LOGS_VIEW->value,
                P::AI_COPILOT_USE->value,
                P::AI_COPILOT_VIEW_USAGE->value,
                P::USERS_VIEW->value,
                P::USERS_HR->value,
                P::USERS_MANAGE->value,
                P::AUDIT_VIEW->value,
                P::ASSESSMENT_VIEW->value,
                P::ASSESSMENT_CONFIG->value,
                P::ASSESSMENT_RESULTS->value,
                P::ASSESSMENT_REPROCESS->value,
                P::EXPORT_REQUEST_VIEW->value,
                P::EXPORT_REQUEST_APPROVE->value,
            ],

            RoleEnum::AiAgent->value => [
                P::CEO_DASH_VIEW->value,
                P::SALES_AI_CONFIG_PROMPT->value,
                P::PROMPT_FULL->value,
                P::AI_LOGS_FULL->value,
                P::ASSESSMENT_VIEW->value,
                P::ASSESSMENT_CONFIG->value,
                P::ASSESSMENT_RESULTS->value,
                P::ASSESSMENT_REPROCESS->value,
                P::EXPORT_REQUEST_VIEW->value,
            ],

            RoleEnum::SystemAdmin->value => [
                P::CEO_DASH_VIEW->value,
                P::CEO_DASH_CONFIG->value,
                P::SALES_AI_CONFIG->value,
                P::PROMPT_ADMIN_CONFIG->value,
                P::AI_LOGS_FULL->value,
                P::USERS_MANAGE->value,
                P::ROLES_MANAGE->value,
                P::INTEGRATION_MANAGE->value,
                P::AUDIT_VIEW->value,
                P::SYSTEM_CONFIG->value,
                P::ASSESSMENT_VIEW->value,
                P::ASSESSMENT_CONFIG->value,
                P::ASSESSMENT_RESULTS->value,
                P::ASSESSMENT_REPROCESS->value,
                P::EXPORT_REQUEST_VIEW->value,
                P::EXPORT_REQUEST_APPROVE->value,
            ],

            RoleEnum::Regulator->value => [
                P::CEO_DASH_VIEW->value,
                P::EXPORT_REQUEST_VIEW->value,
            ],

            RoleEnum::Individual->value     => [],
            RoleEnum::TrainingCenter->value => [],
            RoleEnum::Assessor->value       => [],
        ];
    }
}

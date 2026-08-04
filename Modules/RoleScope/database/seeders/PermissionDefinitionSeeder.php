<?php

namespace Modules\RoleScope\Database\Seeders;

use App\Enums\PermissionEnum;
use Illuminate\Database\Seeder;
use Modules\RoleScope\Models\PermissionDefinition;

/**
 * SRS01-FR-RBAC-002 (GAP_ANALYSIS_v1.0.md §3.3 RBAC-01): nạp catalog resource+action
 * cho toàn bộ PermissionEnum hiện có (parse theo "resource.action"). sensitivity=high
 * khớp đúng danh sách NON_DELEGABLE trong CreateDelegationAction (nhất quán 1 nguồn).
 */
class PermissionDefinitionSeeder extends Seeder
{
    private const HIGH_SENSITIVITY = [
        'system.config',
        'users.manage',
        'roles.manage',
        'integration.manage',
        'audit.view',
    ];

    /** Permission có ý nghĩa khi giới hạn theo branch/dept — RBAC-02. */
    private const SCOPE_AWARE_PREFIXES = ['open_decision', 'tasks', 'sop', 'business_project'];

    public function run(): void
    {
        foreach (PermissionEnum::cases() as $permission) {
            $name = $permission->value;
            [$resource, $action] = str_contains($name, '.')
                ? explode('.', $name, 2)
                : [$name, 'default'];

            PermissionDefinition::updateOrCreate(
                ['permission_name' => $name],
                [
                    'resource'              => $resource,
                    'action'                => $action,
                    'default_scope'         => 'tenant',
                    'constrained_by_scope'  => in_array($resource, self::SCOPE_AWARE_PREFIXES, true),
                    'sensitivity'           => in_array($name, self::HIGH_SENSITIVITY, true) ? 'high' : 'normal',
                ],
            );
        }

        $this->command?->info('  ✓ Permission Definition catalog: ' . count(PermissionEnum::cases()) . ' permission(s).');
    }
}

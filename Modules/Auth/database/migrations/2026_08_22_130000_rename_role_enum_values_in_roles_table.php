<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const RENAMES = [
        'ceo'         => 'business_admin',
        'hr'          => 'org_manager',
        'viewer'      => 'regulator',
        'ai_operator' => 'ai_agent',
    ];

    private const DELETIONS = [
        'sales',
        'ops',
        'marketing',
        'lead_consultant',
        'consultant',
        'ba',
        'pm',
        'customer_success',
    ];

    private const NEW_ROLES = [
        'individual',
        'training_center',
        'assessor',
    ];

    public function up(): void
    {
        foreach (self::RENAMES as $from => $to) {
            DB::table('roles')->where('name', $from)->update(['name' => $to]);
        }

        foreach (self::DELETIONS as $name) {
            $roleIds = DB::table('roles')->where('name', $name)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('model_has_roles')->where('role_id', $roleId)->delete();
                DB::table('role_has_permissions')->where('role_id', $roleId)->delete();
            }

            DB::table('roles')->where('name', $name)->delete();
        }

        foreach (self::NEW_ROLES as $name) {
            $exists = DB::table('roles')->where('name', $name)->where('guard_name', 'web')->exists();

            if (! $exists) {
                DB::table('roles')->insert([
                    'name'       => $name,
                    'guard_name' => 'web',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        foreach (self::NEW_ROLES as $name) {
            $roleIds = DB::table('roles')->where('name', $name)->pluck('id');

            foreach ($roleIds as $roleId) {
                DB::table('model_has_roles')->where('role_id', $roleId)->delete();
                DB::table('role_has_permissions')->where('role_id', $roleId)->delete();
            }

            DB::table('roles')->where('name', $name)->delete();
        }

        foreach (self::RENAMES as $from => $to) {
            DB::table('roles')->where('name', $to)->update(['name' => $from]);
        }
    }
};

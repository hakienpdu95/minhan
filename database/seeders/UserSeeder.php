<?php

namespace Database\Seeders;

use App\Enums\RoleEnum;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        DemoData::refuseInProduction();

        $org = Organization::where('slug', 'demo')->firstOrFail();

        $definitions = [
            ['name' => 'Individual User',      'email' => 'individual@demo.test',      'role' => RoleEnum::Individual],
            ['name' => 'Org Manager',          'email' => 'org_manager@demo.test',     'role' => RoleEnum::OrgManager],
            ['name' => 'Training Center',      'email' => 'training_center@demo.test', 'role' => RoleEnum::TrainingCenter],
            ['name' => 'Assessor User',        'email' => 'assessor@demo.test',        'role' => RoleEnum::Assessor],
            ['name' => 'Business Admin',       'email' => 'business_admin@demo.test',  'role' => RoleEnum::BusinessAdmin],
            ['name' => 'System Admin',         'email' => 'admin@demo.test',           'role' => RoleEnum::SystemAdmin],
            ['name' => 'Regulator User',       'email' => 'regulator@demo.test',       'role' => RoleEnum::Regulator],
            ['name' => 'AI Agent',             'email' => 'ai_agent@demo.test',        'role' => RoleEnum::AiAgent],
        ];

        setPermissionsTeamId($org->id);

        foreach ($definitions as $def) {
            $user = User::firstOrCreate(
                ['email' => $def['email']],
                [
                    'name'              => $def['name'],
                    'password'          => Hash::make('password'),
                    'organization_id'   => $org->id,
                    'email_verified_at' => now(),
                ]
            );

            $user->syncRoles([$def['role']->value]);
        }

        setPermissionsTeamId(null);

        $businessAdmin = User::where('email', 'business_admin@demo.test')->first();
        $org->update(['owner_id' => $businessAdmin->id]);
    }
}

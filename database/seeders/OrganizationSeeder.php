<?php

namespace Database\Seeders;

use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class OrganizationSeeder extends Seeder
{
    public function run(): void
    {
        $org = Organization::firstOrCreate(
            ['slug' => 'demo'],
            [
                'name'     => 'Demo Organization',
                'slug'     => 'demo',
                'status'   => 'active',
                'org_type' => 'enterprise',
            ]
        );

        // settings không còn là cột JSON trên organizations — lưu key-value
        // trong organization_settings (xem migrate_organizations_settings_json_to_table).
        $now = now();
        DB::table('organization_settings')->updateOrInsert(
            ['organization_id' => $org->id, 'key' => 'timezone'],
            ['value' => 'Asia/Ho_Chi_Minh', 'type' => 'string', 'created_at' => $now, 'updated_at' => $now]
        );
        DB::table('organization_settings')->updateOrInsert(
            ['organization_id' => $org->id, 'key' => 'locale'],
            ['value' => 'vi', 'type' => 'string', 'created_at' => $now, 'updated_at' => $now]
        );
    }
}
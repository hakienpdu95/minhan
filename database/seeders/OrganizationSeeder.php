<?php

namespace Database\Seeders;

use App\Shared\Tenancy\Models\Organization;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

        $org->markSynthetic(); // tổ chức "demo" chỉ chứa dữ liệu mẫu

        // settings không còn là cột JSON trên organizations — lưu key-value
        // trong organization_settings (xem migrate_organizations_settings_json_to_table).
        $now = now();
        $this->upsertSetting($org->id, 'timezone', 'Asia/Ho_Chi_Minh', $now);
        $this->upsertSetting($org->id, 'locale', 'vi', $now);
    }

    private function upsertSetting(string $organizationId, string $key, string $value, \DateTimeInterface $now): void
    {
        $query = DB::table('organization_settings')
            ->where('organization_id', $organizationId)
            ->where('key', $key);

        if ($query->exists()) {
            $query->update(['value' => $value, 'type' => 'string', 'updated_at' => $now]);
        } else {
            DB::table('organization_settings')->insert([
                'id'              => (string) Str::uuid7(),
                'organization_id' => $organizationId,
                'key'             => $key,
                'value'           => $value,
                'type'            => 'string',
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
        }
    }
}
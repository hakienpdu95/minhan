<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $roleIds = DB::table('roles')
            ->whereNull('organization_id')
            ->whereIn('name', ['owner', 'admin', 'manager', 'member'])
            ->pluck('id', 'name');

        if ($roleIds->isEmpty()) {
            return;
        }

        $existing = DB::table('memberships')
            ->pluck('organization_id', 'person_id')
            ->flatMap(fn ($orgId, $personId) => ["{$personId}:{$orgId}" => true]);

        DB::table('organization_members')
            ->join('persons', 'persons.user_id', '=', 'organization_members.user_id')
            ->where('organization_members.status', 'active')
            ->orderBy('organization_members.id')
            ->select(
                'organization_members.id',
                'organization_members.organization_id',
                'organization_members.role',
                'organization_members.joined_at',
                'persons.id as person_id'
            )
            ->chunk(500, function ($rows) use ($roleIds, $existing) {
                $now     = now();
                $inserts = [];

                foreach ($rows as $row) {
                    $roleId = $roleIds[$row->role] ?? null;
                    if ($roleId === null) {
                        continue;
                    }
                    if (isset($existing["{$row->person_id}:{$row->organization_id}"])) {
                        continue;
                    }

                    $inserts[] = [
                        'id'              => (string) Str::uuid7(),
                        'person_id'       => $row->person_id,
                        'organization_id' => $row->organization_id,
                        'role_id'         => $roleId,
                        'effective_from'  => $row->joined_at ?? $now,
                        'effective_to'    => null,
                        'status'          => 'active',
                        'created_at'      => $now,
                        'updated_at'      => $now,
                    ];
                }

                if (! empty($inserts)) {
                    DB::table('memberships')->insert($inserts);
                }
            });
    }

    public function down(): void
    {
        //
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memberships')) {
            return;
        }

        Schema::create('memberships', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('person_id')->constrained('persons')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->dateTime('effective_from');
            $table->dateTime('effective_to')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['person_id', 'status']);
            $table->index(['organization_id', 'status']);
        });

        $this->backfillFromOrganizationMembers();
    }

    private function backfillFromOrganizationMembers(): void
    {
        $roleIds = DB::table('roles')
            ->whereNull('organization_id')
            ->whereIn('name', ['owner', 'admin', 'manager', 'member'])
            ->pluck('id', 'name');

        if ($roleIds->isEmpty()) {
            return;
        }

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
            ->chunk(500, function ($rows) use ($roleIds) {
                $now = now();
                $inserts = [];

                foreach ($rows as $row) {
                    $roleId = $roleIds[$row->role] ?? null;
                    if ($roleId === null) {
                        continue;
                    }

                    $inserts[] = [
                        'id'              => (string) Str::ulid(),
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
        Schema::dropIfExists('memberships');
    }
};

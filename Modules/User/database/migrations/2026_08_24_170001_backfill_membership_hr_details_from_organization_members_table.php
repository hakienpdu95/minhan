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

        $memberships = DB::table('memberships')
            ->get(['id', 'person_id', 'organization_id'])
            ->keyBy(fn ($m) => "{$m->person_id}:{$m->organization_id}");

        $membershipStatusFor = static function (string $omStatus): string {
            return match ($omStatus) {
                'active', 'paused' => 'active',
                'suspended'        => 'expired',
                default            => 'terminated',
            };
        };

        DB::table('organization_members')
            ->join('persons', 'persons.user_id', '=', 'organization_members.user_id')
            ->orderBy('organization_members.id')
            ->select('organization_members.*', 'persons.id as person_id')
            ->chunk(500, function ($rows) use ($roleIds, $memberships, $membershipStatusFor) {
                $now = now();

                foreach ($rows as $row) {
                    $key = "{$row->person_id}:{$row->organization_id}";
                    $membership = $memberships[$key] ?? null;

                    if ($membership === null) {
                        $roleId = $roleIds[$row->role] ?? null;
                        if ($roleId === null) {
                            continue;
                        }

                        $membershipId = (string) Str::uuid7();

                        DB::table('memberships')->insert([
                            'id'              => $membershipId,
                            'person_id'       => $row->person_id,
                            'organization_id' => $row->organization_id,
                            'role_id'         => $roleId,
                            'effective_from'  => $row->joined_at ?? $now,
                            'effective_to'    => $row->left_at,
                            'status'          => $membershipStatusFor($row->status),
                            'created_at'      => $now,
                            'updated_at'      => $now,
                        ]);

                        $membership = (object) ['id' => $membershipId];
                        $memberships[$key] = $membership;
                    }

                    if (DB::table('membership_hr_details')->where('membership_id', $membership->id)->exists()) {
                        continue;
                    }

                    DB::table('membership_hr_details')->insert([
                        'id'                      => (string) Str::uuid7(),
                        'membership_id'           => $membership->id,
                        'hr_status'               => $row->status,
                        'department'              => $row->department,
                        'left_at'                 => $row->left_at,
                        'exit_reason'             => $row->exit_reason,
                        'exit_initiated_by'       => $row->exit_initiated_by,
                        'job_title_at_exit'       => $row->job_title_at_exit,
                        'department_at_exit'      => $row->department_at_exit,
                        'role_at_exit'            => $row->role_at_exit,
                        'account_was_org_created' => $row->account_was_org_created,
                        'contract_end_date'       => $row->contract_end_date,
                        'auto_suspended_at'       => $row->auto_suspended_at,
                        'last_active_at'          => $row->last_active_at,
                        'effective_left_at'       => $row->effective_left_at,
                        'offboarded_at'           => $row->offboarded_at,
                        'late_offboard_gap_days'  => $row->late_offboard_gap_days,
                        'created_at'              => $now,
                        'updated_at'              => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        //
    }
};

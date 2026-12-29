<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Enums\ExitReason;
use Modules\Organization\Enums\MemberStatus;

class MembershipHrDetail extends Model
{
    use HasUuids;

    protected $fillable = [
        'membership_id',
        'hr_status',
        'department',
        'left_at',
        'exit_reason',
        'exit_initiated_by',
        'job_title_at_exit',
        'department_at_exit',
        'role_at_exit',
        'account_was_org_created',
        'contract_end_date',
        'auto_suspended_at',
        'last_active_at',
        'effective_left_at',
        'offboarded_at',
        'late_offboard_gap_days',
    ];

    protected function casts(): array
    {
        return [
            'hr_status'               => MemberStatus::class,
            'exit_reason'             => ExitReason::class,
            'left_at'                 => 'datetime',
            'contract_end_date'       => 'date:Y-m-d',
            'auto_suspended_at'       => 'datetime',
            'last_active_at'          => 'datetime',
            'effective_left_at'       => 'datetime',
            'offboarded_at'           => 'datetime',
            'account_was_org_created' => 'boolean',
        ];
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}

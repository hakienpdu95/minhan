<?php

namespace App\Console\Commands;

use App\Enums\MembershipStatus;
use App\Models\Membership;
use Illuminate\Console\Command;
use Modules\Organization\Enums\MemberStatus;
use Modules\Organization\Models\OrganizationMember;

class VerifyMembershipsSyncCommand extends Command
{
    protected $signature = 'memberships:verify-sync';
    protected $description = 'Đối chiếu organization_members active với memberships active, báo cáo lệch dữ liệu';

    public function handle(): int
    {
        $omPairs = OrganizationMember::query()
            ->where('status', MemberStatus::Active->value)
            ->join('persons', 'persons.user_id', '=', 'organization_members.user_id')
            ->select('persons.id as person_id', 'organization_members.organization_id')
            ->get()
            ->map(fn ($row) => $row->person_id . ':' . $row->organization_id)
            ->unique()
            ->sort()
            ->values();

        $membershipPairs = Membership::query()
            ->where('status', MembershipStatus::Active->value)
            ->get(['person_id', 'organization_id'])
            ->map(fn ($row) => $row->person_id . ':' . $row->organization_id)
            ->unique()
            ->sort()
            ->values();

        $missingInMemberships = $omPairs->diff($membershipPairs);
        $missingInOrgMembers   = $membershipPairs->diff($omPairs);

        if ($missingInMemberships->isEmpty() && $missingInOrgMembers->isEmpty()) {
            $this->info('memberships và organization_members đang đồng bộ — không phát hiện lệch.');

            return Command::SUCCESS;
        }

        if ($missingInMemberships->isNotEmpty()) {
            $this->error('Active trong organization_members nhưng KHÔNG có trong memberships:');
            foreach ($missingInMemberships as $pair) {
                $this->line('  - ' . $pair);
            }
        }

        if ($missingInOrgMembers->isNotEmpty()) {
            $this->error('Active trong memberships nhưng KHÔNG có trong organization_members:');
            foreach ($missingInOrgMembers as $pair) {
                $this->line('  - ' . $pair);
            }
        }

        return Command::FAILURE;
    }
}

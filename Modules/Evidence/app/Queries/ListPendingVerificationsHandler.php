<?php

namespace Modules\Evidence\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Evidence\Enums\ClarificationRequestStatus;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;

class ListPendingVerificationsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListPendingVerificationsQuery $query */

        return Evidence::query()
            ->visibleTo($query->reviewer)
            ->whereHas('verification', fn ($q) => $q->where('verification_status', EvidenceVerificationStatus::Pending->value))
            ->with([
                'person',
                'organization',
                'clarificationRequests' => fn ($q) => $q->where('status', ClarificationRequestStatus::Open),
                'criterionMappings.criterion.proficiencyLevel.competencyVersion.competency',
            ])
            ->withCount('files')
            ->oldest('received_at')
            ->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

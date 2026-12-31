<?php

namespace Modules\Evidence\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Evidence\Enums\EvidenceVerificationStatus;
use Modules\Evidence\Models\Evidence;

class ListPendingVerificationsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListPendingVerificationsQuery $query */

        return Evidence::query()
            ->reviewableBy($query->reviewer)
            ->whereHas('verification', fn ($q) => $q->where('verification_status', EvidenceVerificationStatus::Pending->value))
            ->with([
                'files',
                'source',
                'person',
                'verification',
                'clarificationRequests' => fn ($q) => $q->latest('created_at'),
                'clarificationRequests.replies.attachedFile',
                'criterionMappings.criterion.proficiencyLevel.competencyVersion.competency',
                'stateTransitions' => fn ($q) => $q->latest('transitioned_at'),
                'stateTransitions.transitionedByUser',
            ])
            ->latest('received_at')
            ->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

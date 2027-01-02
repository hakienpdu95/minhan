<?php

namespace Modules\Evidence\Queries;

use App\Models\Person;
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
        $sort = match ($query->sort) {
            'title'  => 'evidences.title',
            'person' => Person::select('full_name')->whereColumn('persons.id', 'evidences.person_id'),
            'files'  => 'files_count',
            default  => 'evidences.received_at',
        };

        return Evidence::query()
            ->visibleTo($query->reviewer)
            ->whereHas('verification', fn ($q) => $q->where('verification_status', EvidenceVerificationStatus::Pending->value))
            ->when($query->term, fn ($q, $term) => $q->where(fn ($any) => $any->where('evidences.title', 'like', $term)->orWhereHas('person', fn ($p) => $p->where('full_name', 'like', $term))))
            ->with([
                'person',
                'organization',
                'clarificationRequests' => fn ($q) => $q->where('status', ClarificationRequestStatus::Open),
                'criterionMappings.criterion.proficiencyLevel.competencyVersion.competency',
            ])
            ->withCount('files')
            ->orderBy($sort, $query->descending ? 'desc' : 'asc')
            ->orderBy('evidences.id')
            ->paginate($query->perPage, ['*'], 'page', $query->page)
            ->withQueryString();
    }
}

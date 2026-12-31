<?php

namespace Modules\Evidence\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Evidence\Models\Evidence;

class ListEvidencesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['title', 'evidence_category', 'intake_status', 'received_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListEvidencesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'received_at';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = Evidence::query()
            ->with(['files.latestScan', 'source', 'verification'])
            ->whereIn('person_id', Person::groupOf($query->personId));

        if ($query->search !== null && $query->search !== '') {
            $q->where('title', 'like', '%' . $query->search . '%');
        }

        if ($query->intakeStatus !== null && $query->intakeStatus !== '') {
            $q->where('intake_status', $query->intakeStatus);
        }

        if ($query->verificationStatus !== null && $query->verificationStatus !== '') {
            $q->whereHas('verification', fn ($v) => $v->where('verification_status', $query->verificationStatus));
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

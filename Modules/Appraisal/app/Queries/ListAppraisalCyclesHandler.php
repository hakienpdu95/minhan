<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Models\AppraisalCycle;

class ListAppraisalCyclesHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['name', 'start_date', 'end_date', 'status', 'created_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListAppraisalCyclesQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'start_date';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = AppraisalCycle::query()->with(['campaign', 'organization'])->withCount([
            'assignments',
            'assignments as submitted_assignments_count' => fn ($builder) => $builder->whereIn('status', [
                AppraisalAssignmentStatus::Submitted->value,
            ]),
        ]);

        if ($query->organizationId !== null) {
            $q->where('organization_id', $query->organizationId);
        }

        if ($query->search !== null && $query->search !== '') {
            $q->where('name', 'like', '%' . $query->search . '%');
        }

        if ($query->status !== null && $query->status !== '') {
            $q->where('status', $query->status);
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

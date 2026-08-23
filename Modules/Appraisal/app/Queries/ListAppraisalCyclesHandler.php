<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Appraisal\Enums\AppraisalAssignmentStatus;
use Modules\Appraisal\Models\AppraisalCycle;

class ListAppraisalCyclesHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListAppraisalCyclesQuery $query */

        $q = AppraisalCycle::query()->with('campaign')->withCount([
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

        $q->orderByDesc('start_date');

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

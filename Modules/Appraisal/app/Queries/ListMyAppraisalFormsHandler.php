<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Database\Eloquent\Collection;
use Modules\Appraisal\Models\AppraisalForm;

class ListMyAppraisalFormsHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): Collection
    {
        /** @var ListMyAppraisalFormsQuery $query */

        return AppraisalForm::query()
            ->whereHas('assignment', fn ($q) => $q->where('assessor_person_id', $query->assessorPersonId))
            ->with(['assignment.subject', 'assignment.cycle'])
            ->orderByDesc('created_at')
            ->get();
    }
}

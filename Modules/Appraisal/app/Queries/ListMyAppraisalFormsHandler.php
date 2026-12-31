<?php

namespace Modules\Appraisal\Queries;

use App\Models\Person;
use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Modules\Appraisal\Models\AppraisalForm;

class ListMyAppraisalFormsHandler implements QueryHandlerInterface
{
    private const SORTABLE = ['status', 'created_at', 'submitted_at'];

    public function handle(QueryInterface $query): LengthAwarePaginator
    {
        /** @var ListMyAppraisalFormsQuery $query */

        $sortField = in_array($query->sortField, self::SORTABLE, true) ? $query->sortField : 'created_at';
        $sortDir   = $query->sortDir === 'asc' ? 'asc' : 'desc';

        $q = AppraisalForm::query()
            ->whereHas('assignment', fn ($a) => $a->whereIn('assessor_person_id', Person::groupOf($query->assessorPersonId)))
            ->with(['assignment.subject', 'assignment.cycle']);

        if ($query->search !== null && $query->search !== '') {
            $term = '%' . $query->search . '%';
            $q->whereHas('assignment', function ($a) use ($term) {
                $a->whereHas('subject', fn ($s) => $s->where('full_name', 'like', $term))
                    ->orWhereHas('cycle', fn ($c) => $c->where('name', 'like', $term));
            });
        }

        if ($query->status !== null && $query->status !== '') {
            $q->where('status', $query->status);
        }

        if ($query->assessmentMethod !== null && $query->assessmentMethod !== '') {
            $q->whereHas('assignment', fn ($a) => $a->where('assessment_method', $query->assessmentMethod));
        }

        $q->orderBy($sortField, $sortDir);

        return $q->paginate($query->perPage, ['*'], 'page', $query->page);
    }
}

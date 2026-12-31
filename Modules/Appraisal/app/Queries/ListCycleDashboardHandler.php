<?php

namespace Modules\Appraisal\Queries;

use App\Shared\Contracts\QueryHandlerInterface;
use App\Shared\Contracts\QueryInterface;
use Illuminate\Support\Carbon;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;

class ListCycleDashboardHandler implements QueryHandlerInterface
{
    public function handle(QueryInterface $query): array
    {
        /** @var ListCycleDashboardQuery $query */
        $cycle = $query->cycle;

        $cycle->loadMissing(['assignments.subject', 'assignments.assessor', 'assignments.form']);

        $matrix = $cycle->assignments
            ->groupBy('subject_person_id')
            ->map(function ($assignments) {
                return [
                    'subject' => $assignments->first()->subject,
                    'methods' => $assignments->keyBy(fn ($a) => $a->assessment_method->value),
                ];
            })
            ->values();

        $now = Carbon::now();
        $doneStatuses = [AppraisalFormStatus::Submitted, AppraisalFormStatus::Completed];
        $overdue = $cycle->assignments->filter(function ($a) use ($now, $doneStatuses) {
            $isDone = $a->form !== null && in_array($a->form->status, $doneStatuses, true);

            return $a->due_date !== null && $a->due_date->lt($now) && ! $isDone;
        })->values();

        $insufficientStats = AppraisalCriterionResult::query()
            ->whereHas('form.assignment', fn ($q) => $q->where('cycle_id', $cycle->id)->consented())
            ->where('is_insufficient_data', true)
            ->with('competency')
            ->get()
            ->groupBy('competency_id')
            ->map(fn ($rows) => [
                'competency' => $rows->first()->competency,
                'count'      => $rows->count(),
            ])
            ->sortByDesc('count')
            ->values();

        return [
            'matrix'              => $matrix,
            'overdue'             => $overdue,
            'insufficient_stats'  => $insufficientStats,
        ];
    }
}

<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalCriterionResult;
use Modules\Evidence\Models\Evidence;
use Modules\Twin\Models\TwinStateNode;
use Modules\Twin\Models\TwinUpdateEvent;

class HandleEvidenceRevocationAction
{
    use AsAction;

    public function handle(Evidence $evidence): Collection
    {
        $affectedPairs = AppraisalCriterionResult::query()
            ->whereHas('resultEvidences.mapping', fn ($q) => $q->where('evidence_id', $evidence->id))
            ->whereHas('form', fn ($q) => $q->where('status', AppraisalFormStatus::Completed->value))
            ->with('form.assignment')
            ->get()
            ->map(fn (AppraisalCriterionResult $r) => [
                'person_id'     => $r->form->assignment->subject_person_id,
                'competency_id' => $r->competency_id,
            ])
            ->unique(fn (array $p) => $p['person_id'] . '|' . $p['competency_id']);

        if ($affectedPairs->isEmpty()) {
            return collect();
        }

        $event = TwinUpdateEvent::create([
            'event_type'         => 'evidence_invalidated',
            'source_object_type' => 'evidence',
            'source_object_id'   => $evidence->id,
        ]);

        $flagged = $affectedPairs->map(function (array $pair) use ($event) {
            $node = TwinStateNode::query()
                ->where('person_id', $pair['person_id'])
                ->where('competency_id', $pair['competency_id'])
                ->first();

            return $node !== null
                ? app(FlagInvalidatedSnapshotAction::class)->handle($node, $event)
                : null;
        })->filter()->values();

        $event->update(['processed_at' => now()]);

        return $flagged;
    }
}

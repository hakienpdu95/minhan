<?php

namespace Modules\Twin\Actions;

use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Twin\Models\TwinUpdateEvent;

class ProcessFormCompletionAction
{
    use AsAction;

    public function handle(AppraisalForm $form): Collection
    {
        $event = TwinUpdateEvent::create([
            'event_type'         => 'appraisal_form_completed',
            'source_object_type' => 'appraisal_form',
            'source_object_id'   => $form->id,
        ]);

        $competencyIds = $form->criterionResults()->distinct()->pluck('competency_id');

        $snapshots = $competencyIds->map(function (string $competencyId) use ($form, $event) {
            return app(RecalculateSnapshotAction::class)->handle(
                subjectPersonId: $form->assignment->subject_person_id,
                competencyId: $competencyId,
                cycleId: $form->assignment->cycle_id,
                frameworkVersionId: $form->framework_version_id,
                event: $event,
            );
        })->filter()->values();

        $event->update(['processed_at' => now()]);

        return $snapshots;
    }
}

<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Twin\Actions\ProcessFormVoidedAction;

class VoidAppraisalFormAction
{
    use AsAction;

    public function handle(AppraisalForm $form): AppraisalForm
    {
        if ($form->status === AppraisalFormStatus::Voided) {
            throw new \DomainException('Phiếu đã bị hủy trước đó.');
        }

        DB::transaction(function () use ($form) {
            $wasCompleted = $form->status === AppraisalFormStatus::Completed;
            $form->update(['status' => AppraisalFormStatus::Voided->value]);

            if ($wasCompleted) {
                app(ProcessFormVoidedAction::class)->handle($form);
            }
            $form->assignment->cycle->refreshStatus();
            ActivityLogger::record('appraisal', 'form.voided', $form, ['assignment_id' => $form->assignment_id, 'was_completed' => $wasCompleted]);
        });

        return $form;
    }
}

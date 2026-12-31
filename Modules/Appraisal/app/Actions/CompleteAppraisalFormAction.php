<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;
use Modules\Twin\Actions\ProcessFormCompletionAction;

class CompleteAppraisalFormAction
{
    use AsAction;

    public function handle(AppraisalForm $form): AppraisalForm
    {
        if ($form->status !== AppraisalFormStatus::Submitted) {
            throw new \DomainException('Chỉ có thể chốt phiếu đã ở trạng thái "Đã nộp".');
        }
        $form->assignment->assertConsent();

        DB::transaction(function () use ($form) {
            $form->update(['status' => AppraisalFormStatus::Completed->value]);

            app(ProcessFormCompletionAction::class)->handle($form);
            $form->assignment->cycle->refreshStatus();
            ActivityLogger::record('appraisal', 'form.completed', $form, ['assignment_id' => $form->assignment_id]);
        });

        return $form;
    }
}

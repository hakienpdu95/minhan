<?php

namespace Modules\Appraisal\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;

class CompleteAppraisalFormAction
{
    use AsAction;

    public function handle(AppraisalForm $form): AppraisalForm
    {
        if ($form->status !== AppraisalFormStatus::Submitted) {
            throw new \DomainException('Chỉ có thể chốt phiếu đã ở trạng thái "Đã nộp".');
        }

        $form->update(['status' => AppraisalFormStatus::Completed->value]);

        return $form;
    }
}

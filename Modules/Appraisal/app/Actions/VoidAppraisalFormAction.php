<?php

namespace Modules\Appraisal\Actions;

use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Appraisal\Enums\AppraisalFormStatus;
use Modules\Appraisal\Models\AppraisalForm;

class VoidAppraisalFormAction
{
    use AsAction;

    public function handle(AppraisalForm $form): AppraisalForm
    {
        if ($form->status === AppraisalFormStatus::Voided) {
            throw new \DomainException('Phiếu đã bị hủy trước đó.');
        }

        $form->update(['status' => AppraisalFormStatus::Voided->value]);

        return $form;
    }
}

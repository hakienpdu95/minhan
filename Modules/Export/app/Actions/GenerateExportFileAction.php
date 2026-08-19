<?php

namespace Modules\Export\Actions;

use Modules\Export\Enums\ExportRequestStatus;
use Modules\Export\Models\ExportRequest;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * SRS01-FR-OPS-002: sinh file thật sau khi ApproveExportRequestAction duyệt.
 * Nguồn dữ liệu cũ (Modules\Deployment\DeploymentTarget + SurveyExportBuilder) đã bị gỡ
 * cùng module Deployment (cleanup/remove-non-competency-modules) — chưa có nguồn dữ liệu
 * mới (Competency/TCD) để nối lại, nên tạm thời đánh Failed thay vì crash Class-not-found.
 */
class GenerateExportFileAction
{
    use AsAction;

    public function handle(ExportRequest $request): ExportRequest
    {
        $request->update([
            'status'           => ExportRequestStatus::Failed->value,
            'rejection_reason' => 'Chưa có nguồn dữ liệu export sau khi loại bỏ module Deployment — cần nối lại với module Competency/TCD mới.',
        ]);

        return $request->refresh();
    }
}

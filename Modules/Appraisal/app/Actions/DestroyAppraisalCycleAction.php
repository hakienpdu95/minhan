<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Models\AppraisalCycle;
use Modules\Appraisal\Models\AppraisalForm;

class DestroyAppraisalCycleAction
{
    use AsAction;

    public function handle(AppraisalCycle $cycle): string
    {
        $name = $cycle->name;
        DB::transaction(function () use ($cycle) {
            // Khóa phiếu trước khi kiểm tra, để không có phiếu nào được chốt giữa lúc xóa.
            AppraisalForm::whereIn('assignment_id', $cycle->assignments()->select('id'))->lockForUpdate()->get();
            if ($count = $cycle->assignments()->scored()->count()) {
                throw new \DomainException("Đợt đánh giá có {$count} phiếu đã chốt nên không xóa được. Hãy hủy các phiếu đó trước.");
            }
            $cycle->delete();
            ActivityLogger::record('appraisal', 'cycle.deleted', $cycle);
        });

        return $name;
    }
}

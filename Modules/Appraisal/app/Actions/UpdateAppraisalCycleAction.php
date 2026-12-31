<?php

namespace Modules\Appraisal\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Appraisal\Data\StoreAppraisalCycleData;
use Modules\Appraisal\Models\AppraisalCycle;

/** Sửa tên và thời gian. Đơn vị của đợt không đổi được vì phiếu đã gắn với đơn vị đó. */
class UpdateAppraisalCycleAction
{
    use AsAction;

    public function handle(AppraisalCycle $cycle, StoreAppraisalCycleData $data): void
    {
        DB::transaction(function () use ($cycle, $data) {
            AppraisalCycle::whereKey($cycle->id)->lockForUpdate()->first();
            $start   = Carbon::parse($data->start_date);
            $end     = $data->end_date === null ? null : Carbon::parse($data->end_date);
            $outside = $cycle->assignments()->where(fn ($q) => $q->whereDate('due_date', '<', $start)->when($end, fn ($q) => $q->orWhereDate('due_date', '>', $end)))->count();
            if ($outside > 0) {
                throw new \DomainException("Có {$outside} phiếu đã giao với hạn chấm nằm ngoài khoảng thời gian mới.");
            }

            $cycle->fill(['name' => $data->name, 'start_date' => $start, 'end_date' => $end]);
            $changed = array_keys($cycle->getDirty());
            $cycle->save();
            ActivityLogger::record('appraisal', 'cycle.updated', $cycle, ['fields' => $changed]);
        });
    }
}

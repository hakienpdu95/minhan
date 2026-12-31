<?php

namespace Modules\Evidence\Actions;

use Illuminate\Support\Facades\DB;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Evidence\Models\EvidenceCriterionMapping;

class DestroyEvidenceCriterionMappingAction
{
    use AsAction;

    public function handle(EvidenceCriterionMapping $mapping): void
    {
        DB::transaction(function () use ($mapping) {
            EvidenceCriterionMapping::whereKey($mapping->id)->lockForUpdate()->get();
            if ($mapping->citations()->exists()) {
                throw new \DomainException('Ánh xạ đã được viện dẫn trong phiếu đánh giá nên không xóa được. Người đánh giá có thể bác bỏ ánh xạ.');
            }
            $mapping->delete();
            ActivityLogger::record('evidence', 'mapping.deleted', $mapping->evidence, ['mapping_id' => $mapping->id, 'criterion_id' => $mapping->criterion_id]);
        });
    }
}

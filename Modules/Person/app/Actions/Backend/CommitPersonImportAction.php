<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Department\Models\Department;
use Modules\Person\Enums\ImportBatchStatus;
use Modules\Person\Enums\PersonSource;
use Modules\Person\Models\ImportBatch;
use Modules\Person\Models\Person;

/**
 * SRS01-FR-OPS-001, SRS01-BR-018 (GAP_ANALYSIS_v1.0.md §3.3 OPS-01): "Bulk import
 * không commit nếu lỗi vượt threshold policy" — OPEN-IAM-11 chưa chốt threshold
 * chính thức, mặc định 50% (nếu quá nửa dòng lỗi, khả năng cao sai template/file,
 * nên chặn toàn bộ thay vì commit rác). Idempotent: batch đã 'completed'/'partial'
 * thì gọi lại chỉ trả nguyên trạng, không tạo trùng.
 */
class CommitPersonImportAction
{
    use AsAction;

    private const MAX_ERROR_RATE = 0.5;

    public function handle(ImportBatch $batch): ImportBatch
    {
        if (in_array($batch->status, [ImportBatchStatus::Completed, ImportBatchStatus::Partial], true)) {
            return $batch; // Đã commit trước đó — idempotent, không làm lại.
        }

        if ($batch->status !== ImportBatchStatus::Validated) {
            throw ValidationException::withMessages(['status' => 'Batch phải ở trạng thái "Đã validate" mới commit được.']);
        }

        $errorRate = $batch->total_rows > 0 ? $batch->invalid_rows / $batch->total_rows : 0;
        if ($errorRate > self::MAX_ERROR_RATE) {
            $batch->update(['status' => ImportBatchStatus::Failed->value]);
            throw ValidationException::withMessages([
                'error_rate' => sprintf('Tỷ lệ lỗi %.0f%% vượt ngưỡng %.0f%% — không commit (SRS01-BR-018). Sửa file và import lại.', $errorRate * 100, self::MAX_ERROR_RATE * 100),
            ]);
        }

        return DB::transaction(function () use ($batch) {
            $batch->update(['status' => ImportBatchStatus::Committing->value]);

            $committed = 0;
            $errorReport = [];

            foreach ($batch->staging_rows as $row) {
                if (!$row['valid']) {
                    $errorReport[] = ['row_number' => $row['row_number'], 'errors' => $row['errors']];
                    continue;
                }

                $departmentId = null;
                if (!empty($row['data']['department_code'])) {
                    $departmentId = Department::withoutTenant()
                        ->where('organization_id', $batch->organization_id)
                        ->where('code', $row['data']['department_code'])
                        ->value('id');
                }

                Person::create([
                    'organization_id' => $batch->organization_id,
                    'legal_name'       => $row['data']['legal_name'],
                    'email'            => $row['data']['email'],
                    'phone'            => $row['data']['phone'],
                    'source'           => PersonSource::Import->value,
                    'created_by'       => $batch->created_by,
                ]);

                $committed++;
            }

            $finalStatus = $committed === $batch->total_rows ? ImportBatchStatus::Completed : ImportBatchStatus::Partial;

            $batch->update([
                'status'         => $finalStatus->value,
                'committed_rows' => $committed,
                'error_report'   => $errorReport,
                'committed_at'   => now(),
                'staging_rows'   => null, // giải phóng JSON lớn sau commit — reconciliation đọc từ error_report + committed_rows
            ]);

            activity()->performedOn($batch)->withProperties([
                'committed' => $committed, 'total' => $batch->total_rows, 'skipped' => count($errorReport),
            ])->log('person_import_committed');

            return $batch;
        });
    }
}

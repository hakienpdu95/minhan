<?php

namespace Modules\Person\Actions\Backend;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Lorisleiva\Actions\Concerns\AsAction;
use Modules\Department\Models\Department;
use Modules\Person\Enums\ImportBatchStatus;
use Modules\Person\Models\ImportBatch;
use Modules\Person\Models\Person;
use Rap2hpoutre\FastExcel\FastExcel;

/**
 * SRS01-FR-OPS-001 (GAP_ANALYSIS_v1.0.md §3.3 OPS-01): bước staging + validate.
 * Idempotency-key = sha256(nội dung file + org + type) — import lại CÙNG file
 * đã completed trả về batch cũ, không tạo trùng (SRS01-BR sát tinh thần "Replay
 * cùng idempotency key -> trả kết quả cũ" của migration:sync).
 */
class UploadAndValidatePersonImportAction
{
    use AsAction;

    public function handle(int $organizationId, UploadedFile $file, int $createdBy): ImportBatch
    {
        $contents        = file_get_contents($file->getRealPath());
        $idempotencyKey  = hash('sha256', $contents . $organizationId . 'persons');

        $existing = ImportBatch::where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return $existing; // Replay cùng file -> trả batch cũ, không parse lại.
        }

        $tempPath = sys_get_temp_dir() . '/person_import_' . \Illuminate\Support\Str::uuid() . '.' . strtolower($file->getClientOriginalExtension());
        $file->move(dirname($tempPath), basename($tempPath));

        try {
            $rows = (new FastExcel())->import($tempPath);
        } finally {
            @unlink($tempPath);
        }

        $stagingRows = [];
        $validCount  = 0;

        foreach ($rows->values() as $index => $row) {
            $rowNumber  = $index + 2;
            $normalized = $this->normalizeRow($row);
            $errors     = $this->validateRow($normalized, $organizationId);

            $isValid = empty($errors);
            if ($isValid) {
                $validCount++;
            }

            $stagingRows[] = [
                'row_number' => $rowNumber,
                'data'       => $normalized,
                'valid'      => $isValid,
                'errors'     => $errors,
            ];
        }

        $totalRows = count($stagingRows);

        return ImportBatch::create([
            'organization_id' => $organizationId,
            'import_type'     => 'persons',
            'idempotency_key' => $idempotencyKey,
            'file_name'       => $file->getClientOriginalName(),
            'status'          => ImportBatchStatus::Validated->value,
            'total_rows'      => $totalRows,
            'valid_rows'      => $validCount,
            'invalid_rows'    => $totalRows - $validCount,
            'staging_rows'    => $stagingRows,
            'created_by'      => $createdBy,
        ]);
    }

    /** @return array<string,mixed> */
    private function normalizeRow(array $row): array
    {
        $byKey = [];
        foreach ($row as $key => $value) {
            $byKey[strtolower(trim((string) $key))] = is_string($value) ? trim($value) : $value;
        }

        return [
            'legal_name'      => $byKey['legal_name'] ?? $byKey['ho_ten'] ?? null,
            'email'           => $byKey['email'] ?? null,
            'phone'           => $byKey['phone'] ?? $byKey['dien_thoai'] ?? null,
            'department_code' => $byKey['department_code'] ?? $byKey['ma_phong_ban'] ?? null,
        ];
    }

    /** @return string[] */
    private function validateRow(array $row, int $organizationId): array
    {
        $validator = Validator::make($row, [
            'legal_name'       => ['required', 'string', 'max:255'],
            'email'            => ['nullable', 'email', 'max:255'],
            'phone'            => ['nullable', 'string', 'max:20'],
            'department_code'  => ['nullable', 'string'],
        ]);

        $errors = [];
        if ($validator->fails()) {
            $errors[] = $validator->errors()->first();
        }

        if (!empty($row['email'])) {
            $dup = Person::withoutTenant()->where('organization_id', $organizationId)->where('email', $row['email'])->exists();
            if ($dup) {
                $errors[] = "Email {$row['email']} đã tồn tại trong hệ thống (nghi trùng — SRS01-BR-008)";
            }
        }

        if (!empty($row['department_code'])) {
            $deptExists = Department::withoutTenant()->where('organization_id', $organizationId)->where('code', $row['department_code'])->exists();
            if (!$deptExists) {
                $errors[] = "Không tìm thấy phòng ban có mã '{$row['department_code']}'";
            }
        }

        return $errors;
    }
}

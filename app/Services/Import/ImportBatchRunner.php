<?php

namespace App\Services\Import;

use App\Enums\ImportBatchStatus as Status;
use App\Enums\ImportRowResult;
use App\Models\DataSource;
use App\Models\ImportBatch;
use App\Models\ReportingPeriod;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Throwable;

/**
 * Nạp một file CSV theo lô, có nhật ký.
 *
 * - Cùng nguồn + loại dữ liệu + kỳ + nội dung file: lô đã hoàn tất thì trả lại lô cũ, không chạy lại.
 *   Lô có dòng lỗi hoặc thất bại thì được chạy lại trên chính bản ghi đó.
 * - Dòng lỗi (DomainException) bị bỏ qua và ghi lại; lỗi ngoài dự kiến làm hủy toàn bộ lô.
 */
class ImportBatchRunner
{
    private const MAX_LOGGED_ERRORS = 200;

    /**
     * @param  list<string>  $columns  các cột bắt buộc phải có ở dòng tiêu đề
     * @param  callable(array<string, string>, ImportBatch): ImportRowResult  $handleRow
     * @param  list<string>  $optional  các cột có thể vắng mặt; vắng thì coi như ô trống
     */
    public function run(
        DataSource $source,
        string $dataset,
        ?ReportingPeriod $period,
        string $path,
        CarbonInterface $cutoff,
        array $columns,
        callable $handleRow,
        ?User $user = null,
        array $optional = [],
        ?ImportScope $scope = null,
    ): ImportBatch {
        if (! $source->is_active) {
            throw new DomainException("Nguồn dữ liệu {$source->code} đã ngừng sử dụng.");
        }
        $period?->assertEditable();

        $rows     = $this->read($path, $columns, $optional);
        $checksum = hash_file('sha256', $path);
        $key      = hash('sha256', implode('|', [$source->id, $dataset, $period?->id ?? '-', $checksum, ...array_filter([$scope?->key])]));

        $batch = ImportBatch::firstOrCreate(['idempotency_key' => $key], [
            'data_source_id' => $source->id,
            'period_id'      => $period?->id,
            'dataset'        => $dataset,
            'organization_id' => $scope?->organizationId,
            'file_name'      => mb_substr($scope->fileName ?? basename($path), 0, 255),
            'checksum'       => $checksum,
            'cutoff_date'    => $cutoff->toDateString(),
            'status'         => Status::Processing,
            'imported_by'    => $user?->id,
        ]);

        try {
            return DB::transaction(function () use ($batch, $rows, $cutoff, $handleRow, $user, $period) {
                // Khóa lô: hai tiến trình nạp cùng file sẽ chạy lần lượt, tiến trình sau thấy lô đã xong.
                $batch = ImportBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();

                if ($batch->status === Status::Completed) {
                    return $batch;
                }

                // Khóa kỳ để không ghi lọt sau khi người khác vừa gửi duyệt.
                $period && ReportingPeriod::whereKey($period->id)->lockForUpdate()->firstOrFail()->assertEditable();

                $counts = array_fill_keys(array_column(ImportRowResult::cases(), 'value'), 0);
                $errors = [];
                $failed = 0;

                foreach ($rows as $line => $row) {
                    try {
                        $counts[$handleRow($row, $batch)->value]++;
                    } catch (DomainException $e) {
                        $failed++;
                        if (count($errors) < self::MAX_LOGGED_ERRORS) {
                            $errors[] = ['line' => $line, 'message' => $e->getMessage()];
                        }
                    }
                }

                $batch->update([
                    ...$counts,
                    'rows_received' => count($rows),
                    'rows_error'    => $failed,
                    'errors'        => $errors ?: null,
                    'status'        => $failed ? Status::CompletedWithErrors : Status::Completed,
                    'cutoff_date'   => $cutoff->toDateString(),
                    'imported_by'   => $user?->id,
                    'finished_at'   => now(),
                ]);
                // Không ghi được nhật ký thì cả lô bị hủy.
                ActivityLogger::record('reporting', 'import.committed', $batch, $batch->logContext($user));

                return $batch;
            });
        } catch (Throwable $e) {
            // Transaction đã hủy nên không dòng nào được ghi; số đếm của lần chạy trước không còn đúng nghĩa.
            ImportBatch::whereKey($batch->id)->where('status', '!=', Status::Completed->value)->update([
                'status'        => Status::Failed->value,
                'rows_received' => 0, 'rows_created' => 0, 'rows_updated' => 0, 'rows_duplicate' => 0, 'rows_error' => 0,
                'errors'        => json_encode([['line' => null, 'message' => 'Lỗi hệ thống: ' . class_basename($e)]]),
                'finished_at'   => now(),
            ]);

            throw $e;
        }
    }

    /**
     * Nhận dấu phẩy hoặc dấu chấm phẩy: Excel cài tiếng Việt lưu CSV bằng dấu chấm phẩy.
     *
     * @return array<int, array<string, string>> khóa là số dòng trong file
     */
    public function read(string $path, array $columns, array $optional): array
    {
        if (! is_file($path) || ($handle = fopen($path, 'r')) === false) {
            throw new DomainException("Không đọc được file {$path}.");
        }

        try {
            $first     = (string) fgets($handle);
            $separator = ! str_contains($first, ',') && str_contains($first, ';') ? ';' : ',';
            rewind($handle);
            $header    = fgetcsv($handle, separator: $separator, escape: '') ?: [];
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($header[0] ?? ''));
            $header    = array_map('trim', $header);

            if ($missing = array_diff($columns, $header)) {
                throw new DomainException('File thiếu cột: ' . implode(', ', $missing) . '. Hãy lưu file ở dạng "CSV UTF-8" và giữ nguyên dòng tiêu đề của file mẫu.');
            }
            // Tên cột gõ sai mà bỏ qua thì mất dữ liệu mà không ai biết.
            if ($unknown = array_diff($header, $columns, $optional)) {
                throw new DomainException('File có cột không nhận ra: ' . implode(', ', $unknown) . '.');
            }
            if (count($header) !== count(array_unique($header))) {
                throw new DomainException('Dòng tiêu đề có cột bị lặp.');
            }

            $rows = [];
            for ($line = 2; ($cells = fgetcsv($handle, separator: $separator, escape: '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                if (! mb_check_encoding($cells, 'UTF-8')) {
                    throw new DomainException("Dòng {$line} không phải UTF-8. Trong Excel hãy chọn lưu dạng \"CSV UTF-8\".");
                }
                if (count($cells) !== count($header)) {
                    throw new DomainException("Dòng {$line} có số cột khác dòng tiêu đề.");
                }
                $rows[$line] = array_combine($header, array_map('trim', $cells)) + array_fill_keys($optional, '');
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }
}

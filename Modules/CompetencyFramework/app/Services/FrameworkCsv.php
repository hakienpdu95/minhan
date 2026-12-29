<?php

namespace Modules\CompetencyFramework\Services;

use App\Services\Import\ImportBatchRunner;
use DomainException;

/**
 * Chuyển qua lại giữa file CSV phẳng và cấu trúc của FrameworkContent. Mỗi dòng là một phần tử, phân biệt bằng cột row_type;
 * dòng con trỏ về Bộ chuẩn và Kỹ năng bằng mã bất biến hoặc mã tham chiếu.
 */
final class FrameworkCsv
{
    public const TYPES = ['khung', 'bo_chuan', 'cap_do', 'ky_nang', 'tieu_chi'];

    public const COLUMNS = [
        'row_type', 'framework_code', 'version', 'legal_basis', 'effective_from', 'effective_to',
        'group_code', 'group_name', 'standard_code', 'standard_ref', 'skill_code', 'skill_ref', 'level',
        'name', 'content', 'autonomy', 'is_critical', 'replaced_by_code',
        'scope_and_exclusion', 'lead_agencies', 'target_audience', 'assessment_basis', 'required_level', 'is_mandatory', 'weight',
    ];

    private const STANDARD = ['scope_and_exclusion', 'lead_agencies', 'target_audience', 'assessment_basis', 'required_level', 'is_mandatory', 'weight'];

    public function __construct(private readonly ImportBatchRunner $reader) {}

    public function toDocument(string $path): array
    {
        $framework = null;
        $standards = $errors = [];
        $blank     = fn (array $values) => array_filter($values, fn ($value) => $value !== '');

        foreach ($this->reader->read($path, ['row_type'], array_slice(self::COLUMNS, 1)) as $line => $row) {
            $row  = array_map(fn ($cell) => preg_replace("/^'(?=[=+\-@])/", '', $cell), $row);
            $type = $row['row_type'];
            $fail = function (string $message) use (&$errors, $line) {
                $errors[] = ['where' => "Dòng {$line}", 'message' => $message];
            };

            if ($type === 'khung') {
                $framework === null ?: $fail('File chỉ được có một dòng khung.');
                $framework ??= $blank(['code' => $row['framework_code'], 'name' => $row['name'], 'description' => $row['content'],
                    ...array_intersect_key($row, array_flip(['version', 'legal_basis', 'effective_from', 'effective_to']))]) + ['_line' => $line];

                continue;
            }
            if (! in_array($type, self::TYPES, true)) {
                $fail("row_type \"{$type}\" không hợp lệ, chỉ nhận: " . implode(', ', self::TYPES) . '.');

                continue;
            }

            if ($type === 'bo_chuan') {
                if ($row['standard_code'] === '' && $row['standard_ref'] === '') {
                    $fail('Thiếu standard_code hoặc standard_ref.');
                } elseif ($this->find($standards, $row['standard_code'], $row['standard_ref']) !== null) {
                    $fail('Bộ chuẩn này đã có ở dòng khác.');
                } else {
                    $standards[] = $blank(['code' => $row['standard_code'], 'ref_code' => $row['standard_ref'], 'name' => $row['name'], 'definition' => $row['content'],
                        ...array_intersect_key($row, array_flip(self::STANDARD))]) + ['group' => $blank(['code' => $row['group_code'], 'name' => $row['group_name']]), '_line' => $line];
                }

                continue;
            }

            $key = $this->find($standards, $row['standard_code'], $row['standard_ref']);
            if ($key === null) {
                $fail('Không thấy dòng bo_chuan của Bộ chuẩn này ở phía trên.');

                continue;
            }
            $standard = &$standards[$key];
            if ($type === 'cap_do') {
                $standard['levels'][] = $blank(['level' => $row['level'], 'behavior' => $row['content'], 'autonomy' => $row['autonomy']]) + ['_line' => $line];
            } elseif ($type === 'ky_nang') {
                $standard['skills'][] = $blank(['code' => $row['skill_code'], 'ref_code' => $row['skill_ref'], 'name' => $row['name'], 'definition' => $row['content'], 'replaced_by_code' => $row['replaced_by_code']]) + ['_line' => $line];
            } else {
                $criterion = $blank(['level' => $row['level'], 'name' => $row['name'], 'description' => $row['content'], 'is_critical' => $row['is_critical']]) + ['_line' => $line];
                if ($row['skill_code'] === '' && $row['skill_ref'] === '') {
                    $standard['criteria'][] = $criterion;
                } elseif (($skill = $this->find($standard['skills'] ?? [], $row['skill_code'], $row['skill_ref'])) !== null) {
                    $standard['skills'][$skill]['criteria'][] = $criterion;
                } else {
                    $fail('Không thấy dòng ky_nang của kỹ năng này ở phía trên.');
                }
            }
            unset($standard);
        }

        return ['format' => FrameworkContent::FORMAT, 'framework' => $framework ?? throw new DomainException('File thiếu dòng khung (row_type = khung).'), 'standards' => $standards, '_errors' => $errors];
    }

    /** @param resource $output */
    public function write(array $document, $output): void
    {
        fwrite($output, "\xEF\xBB\xBF");
        $put = function (array $row) use ($output) {
            $cells = array_map(function ($column) use ($row) {
                $value = $row[$column] ?? '';
                $value = is_bool($value) ? (string) (int) $value : (string) $value;

                // Excel coi ô bắt đầu bằng các dấu này là công thức; khi nạp lại dấu nháy được bỏ đi.
                return preg_match('/^[=+\-@]/', $value) ? "'{$value}" : $value;
            }, self::COLUMNS);
            fputcsv($output, $cells, escape: '');
        };
        $framework = $document['framework'];
        $put(array_combine(self::COLUMNS, self::COLUMNS));
        $put(['row_type' => 'khung', 'framework_code' => $framework['code'], 'content' => $framework['description'] ?? null] + $framework);

        foreach ($document['standards'] as $standard) {
            $key = ['standard_code' => $standard['code'] ?? null, 'standard_ref' => $standard['ref_code'] ?? null];
            $put(['row_type' => 'bo_chuan', 'group_code' => $standard['group']['code'], 'group_name' => $standard['group']['name'], 'content' => $standard['definition']] + $key + $standard);
            foreach ($standard['levels'] ?? [] as $level) {
                $put(['row_type' => 'cap_do', 'level' => $level['level'], 'content' => $level['behavior'], 'autonomy' => $level['autonomy']] + $key);
            }
            $criterion = fn (array $item, array $key) => $put(['row_type' => 'tieu_chi', 'content' => $item['description']] + $key + $item);
            foreach ($standard['criteria'] ?? [] as $item) {
                $criterion($item, $key);
            }
            foreach ($standard['skills'] ?? [] as $skill) {
                $skillKey = $key + ['skill_code' => $skill['code'] ?? null, 'skill_ref' => $skill['ref_code'] ?? null];
                $put(['row_type' => 'ky_nang', 'content' => $skill['definition'] ?? null] + $skillKey + $skill);
                foreach ($skill['criteria'] ?? [] as $item) {
                    $criterion($item, $skillKey);
                }
            }
        }
    }

    private function find(array $items, string $code, string $ref): ?int
    {
        foreach ($items as $key => $item) {
            if (($code !== '' && ($item['code'] ?? '') === $code) || ($ref !== '' && ($item['ref_code'] ?? '') === $ref)) {
                return $key;
            }
        }

        return null;
    }
}

<?php

namespace Modules\CompetencyFramework\Services;

use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Models\BaselineEvidenceRule;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\Evidence\Enums\EvidenceCategory;
use Modules\RoleProfile\Enums\JobPositionSectorType;

/** Nhập gợi ý minh chứng từ file CSV vào tiêu chí của một khung còn là nháp. Thay toàn bộ gợi ý cũ của khung; có một lỗi thì không ghi gì. */
class EvidenceSuggestionImporter
{
    public const COLUMNS = ['standard_ref', 'levels', 'sector', 'evidence_type', 'description', 'valid_months'];

    /** @param string $prefix thêm trước mã trong file, dùng khi nhập cho bản mẫu MAU-* */
    public function import(CompetencyFramework $framework, string $path, string $prefix = ''): int
    {
        $framework->assertEditable();
        $criteria = [];
        foreach ($framework->competencyVersions()->with('proficiencyLevels.criteria')->get() as $version) {
            foreach ($version->proficiencyLevels as $level) {
                // Tiêu chí của riêng một kỹ năng không nhận gợi ý chung của cả năng lực.
                $criteria[$version->competency->code][$level->level_code] = $level->criteria->whereNull('skill_version_id')->pluck('id')->all();
            }
        }

        [$rows, $errors] = [[], []];
        foreach ($this->read($path) as $line => $row) {
            $code   = $prefix . $row['standard_ref'];
            $sector = JobPositionSectorType::tryFrom($row['sector']);
            $type   = EvidenceCategory::tryFrom($row['evidence_type']);
            $error  = match (true) {
                ! isset($criteria[$code])                                       => "không có Bộ chuẩn {$code} trong khung",
                $sector === null                                                => "khối \"{$row['sector']}\" không hợp lệ",
                $type === null                                                  => "loại minh chứng \"{$row['evidence_type']}\" không hợp lệ",
                $row['description'] === ''                                      => 'thiếu mô tả',
                $row['valid_months'] !== '' && ! preg_match('/^[1-9]\d{0,2}$/', $row['valid_months']) => 'số tháng phải là số nguyên dương',
                default                                                         => null,
            };
            foreach ($error ? [] : explode(';', $row['levels']) as $level) {
                $ids = $criteria[$code][trim($level)] ?? [];
                if ($ids === []) {
                    $error = "{$code} chưa có tiêu chí ở mức " . trim($level);
                    break;
                }
                foreach ($ids as $id) {
                    $rows[] = ['criterion_id' => $id, 'evidence_type' => $type, 'sector_type' => $sector, 'description' => $row['description'], 'valid_months' => $row['valid_months'] === '' ? null : (int) $row['valid_months']];
                }
            }
            $error && $errors[] = "Dòng {$line}: {$error}.";
        }
        if ($errors !== [] || $rows === []) {
            throw new DomainException($errors === [] ? 'File không có dòng nào.' : implode(' ', array_slice($errors, 0, 10)));
        }

        return DB::transaction(function () use ($framework, $criteria, $rows) {
            BaselineEvidenceRule::whereIn('criterion_id', collect($criteria)->flatten())->get()->each->forceDelete();
            array_map(BaselineEvidenceRule::create(...), $rows);
            ActivityLogger::record('competency', 'framework.evidence_suggestions_imported', $framework, ['count' => count($rows)]);

            return count($rows);
        });
    }

    /** @return iterable<int, array<string, string>> số dòng trong file => các cột */
    private function read(string $path): iterable
    {
        $file = is_file($path) ? fopen($path, 'r') : false;
        if ($file === false) {
            throw new DomainException("Không đọc được {$path}.");
        }
        try {
            $header = fgetcsv($file, escape: '') ?: [];
            $header && $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            if ($header !== self::COLUMNS) {
                throw new DomainException('Dòng tiêu đề phải là: ' . implode(',', self::COLUMNS) . '.');
            }
            for ($line = 2; ($cells = fgetcsv($file, escape: '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                count($cells) === count($header) || throw new DomainException("Dòng {$line} có " . count($cells) . ' cột, cần ' . count($header) . '.');
                yield $line => array_map('trim', array_combine($header, $cells));
            }
        } finally {
            fclose($file);
        }
    }
}

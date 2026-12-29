<?php

namespace Modules\CompetencyFramework\Services;

use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\CompetencyFramework\Enums\CompetencyFrameworkStatus;
use Modules\CompetencyFramework\Enums\ProficiencyScale;
use Modules\CompetencyFramework\Models\Competency;
use Modules\CompetencyFramework\Models\CompetencyDomain;
use Modules\CompetencyFramework\Models\CompetencyFramework;
use Modules\CompetencyFramework\Models\CompetencyVersion;
use Modules\CompetencyFramework\Models\Criterion;
use Modules\CompetencyFramework\Models\ProficiencyLevel;
use Modules\CompetencyFramework\Models\Skill;
use Modules\CompetencyFramework\Models\SkillVersion;
use Modules\CompetencyFramework\Support\OpenCode;

/**
 * Nhập một phiên bản khung từ cấu trúc của FrameworkContent.
 *
 * - Chỉ ghi vào bản nháp; phiên bản chưa có thì tạo nháp mới. Phiên bản khác bản nháp bị từ chối.
 * - Trường vắng mặt hoặc trống thì giữ nguyên. Bộ chuẩn không có trong file thì giữ nguyên. Danh sách kỹ năng, tiêu chí có trong file thì thay toàn bộ danh sách cũ.
 * - Bộ chuẩn đang dùng chung với khung khác thì nhân bản rồi mới sửa, nên khung kia không đổi theo.
 * - Nạp lại cùng một file không đổi gì.
 */
class FrameworkImporter
{
    /** Tiền tố dành cho khung mẫu, được miễn khóa ở CSDL nên người dùng không được đặt. */
    public const SAMPLE_PREFIX = 'MAU-';

    private const DOCUMENT = ['format', 'framework', 'standards'];

    private const FRAMEWORK = ['code' => 50, 'version' => 20, 'name' => 255, 'description' => 5000, 'legal_basis' => 500, 'effective_from' => 10, 'effective_to' => 10];

    private const STANDARD = ['name' => 255, 'definition' => 5000, 'scope_and_exclusion' => 5000, 'lead_agencies' => 2000, 'target_audience' => 2000, 'assessment_basis' => 2000];

    private const SKILL = ['name' => 255, 'definition' => 5000, 'replaced_by_code' => 50];

    private const LABELS = [
        'name' => 'tên', 'definition' => 'định nghĩa', 'scope_and_exclusion' => 'phạm vi', 'lead_agencies' => 'chủ thể kiến tạo', 'target_audience' => 'đối tượng',
        'assessment_basis' => 'chuẩn đánh giá', 'levels' => 'mô tả cấp độ', 'required_level_id' => 'mức yêu cầu', 'is_mandatory' => 'bắt buộc', 'weight' => 'trọng số',
        'description' => 'mô tả', 'legal_basis' => 'căn cứ', 'effective_from' => 'ngày hiệu lực', 'effective_to' => 'ngày hết hiệu lực',
    ];

    private FrameworkImportReport $report;

    /** Kết quả nếu ghi ngay bây giờ; không để lại gì trong CSDL. */
    public function preview(array $document): FrameworkImportReport
    {
        DB::beginTransaction();
        try {
            return $this->run($document);
        } finally {
            DB::rollBack();
        }
    }

    public function import(array $document, ?string $actorId = null): FrameworkImportReport
    {
        return DB::transaction(function () use ($document, $actorId) {
            $report = $this->run($document);
            if ($report->errors) {
                throw new DomainException('File còn ' . count($report->errors) . ' lỗi, chưa ghi gì. ' . $report->errors[0]['where'] . ': ' . $report->errors[0]['message']);
            }
            if ($report->hasChanges()) {
                ActivityLogger::log('competency', 'framework.imported', CompetencyFramework::find($report->frameworkId), [
                    'actor_id' => $actorId, 'created' => $report->created, 'updated' => $report->updated, 'unchanged' => $report->unchanged,
                ]);
            }

            return $report;
        });
    }

    private function run(array $document): FrameworkImportReport
    {
        $this->report = new FrameworkImportReport;
        foreach ($document['_errors'] ?? [] as $error) {
            $this->report->error($error['where'], $error['message']);
        }
        if (($document['format'] ?? null) !== FrameworkContent::FORMAT) {
            throw new DomainException('Không phải file khung năng lực: thiếu "format": "' . FrameworkContent::FORMAT . '".');
        }
        $this->keys($document, self::DOCUMENT, 'File');
        $standards = $this->items($document, 'standards', 'File') ?? [];
        $framework = $this->framework($document['framework'] ?? null);

        $order = (int) $framework->frameworkCompetencies()->max('sort_order');
        $seen  = [];
        foreach ($standards as $i => $row) {
            $where = $this->where($row, 'Bộ chuẩn thứ ' . ($i + 1) . (is_scalar($row['ref_code'] ?? null) ? " ({$row['ref_code']})" : ''));
            $competency = $this->competency($row, $where);
            if ($competency === null) {
                continue;
            }
            if (isset($seen[$competency->id])) {
                $this->report->error($where, 'Bộ chuẩn bị lặp trong file.');

                continue;
            }
            $seen[$competency->id] = true;
            $this->standard($framework, $competency, $row, $where, $order);
        }

        $this->checkReplacements($framework);
        $this->comparePrevious($framework);

        return $this->report;
    }

    private function framework(mixed $row): CompetencyFramework
    {
        if (! is_array($row)) {
            throw new DomainException('File thiếu phần "framework".');
        }
        $where = $this->where($row, 'Khung');
        $this->keys($row, array_keys(self::FRAMEWORK), $where);
        $data = $this->texts($row, self::FRAMEWORK, $where);
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $data['code'] ?? '') || ! preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $data['version'] ?? '')) {
            throw new DomainException('Khung thiếu mã hoặc phiên bản, hoặc có ký tự ngoài chữ không dấu, số, dấu chấm, gạch ngang, gạch dưới.');
        }
        $this->report->reference = "{$data['code']} {$data['version']}";

        $framework = CompetencyFramework::withTrashed()->where(['code' => $data['code'], 'version' => $data['version']])->lockForUpdate()->first() ?? new CompetencyFramework;
        if ($framework->trashed()) {
            throw new DomainException("Phiên bản {$this->report->reference} đã bị xóa. Hãy dùng số phiên bản khác.");
        }
        if ($framework->exists && ! $framework->status->isEditable()) {
            throw new DomainException("Phiên bản {$this->report->reference} đang ở trạng thái \"{$framework->status->label()}\", không ghi đè được. Hãy đổi số phiên bản trong file để tạo bản nháp mới.");
        }

        foreach (['effective_from', 'effective_to'] as $field) {
            if (isset($data[$field]) && ! Carbon::canBeCreatedFromFormat($data[$field], 'Y-m-d')) {
                $this->report->error($where, "{$field} phải là ngày dạng năm-tháng-ngày, ví dụ 2027-01-01.");
                unset($data[$field]);
            }
        }
        $this->report->isNew = ! $framework->exists;
        if ($this->report->isNew && ! isset($data['name'])) {
            $this->report->error($where, 'Thiếu tên khung.');
            $data['name'] = '?';
        }
        $framework->fill($data + ($framework->exists ? [] : ['status' => CompetencyFrameworkStatus::Draft]));
        if ($framework->effective_from && $framework->effective_to?->lt($framework->effective_from)) {
            $this->report->error($where, 'Ngày hết hiệu lực trước ngày hiệu lực.');
        }
        if ($this->report->isNew) {
            $this->report->changes[] = "Tạo bản nháp {$this->report->reference}.";
        } elseif ($framework->isDirty()) {
            $this->report->changes[] = 'Khung: sửa ' . $this->labels(array_keys($framework->getDirty())) . '.';
        }
        $framework->save();
        $this->report->frameworkId = $framework->id;

        return $framework;
    }

    /** Tìm Bộ chuẩn theo mã bất biến, rồi theo nhóm và mã tham chiếu; chưa có thì tạo. */
    private function competency(mixed $row, string $where): ?Competency
    {
        if (! is_array($row)) {
            $this->report->error($where, 'Không đúng cấu trúc.');

            return null;
        }
        $this->keys($row, ['code', 'ref_code', 'group', ...array_keys(self::STANDARD), 'levels', 'criteria', 'skills', 'required_level', 'is_mandatory', 'weight'], $where);
        ['code' => $code, 'ref_code' => $ref] = $this->texts($row, ['code' => 20, 'ref_code' => 50], $where) + ['code' => null, 'ref_code' => null];
        $group = is_array($row['group'] ?? null) ? $row['group'] : [];
        $this->keys($group, ['code', 'name'], $where);
        $group = $this->texts($group, ['code' => 50, 'name' => 255], $where);

        if ($code !== null && ! OpenCode::isValid(OpenCode::STANDARD, $code)) {
            $this->report->error($where, "Mã bất biến \"{$code}\" sai dạng. Bỏ trống nếu là Bộ chuẩn mới, hệ thống tự cấp mã.");

            return null;
        }

        $byCode = $code === null ? null : Competency::withTrashed()->with('domain')->where('open_code', $code)->first();
        $domain = isset($group['code']) ? CompetencyDomain::withTrashed()->where('code', $group['code'])->first() : null;
        $byRef  = $domain && $ref !== null ? Competency::withTrashed()->with('domain')->where(['domain_id' => $domain->id, 'code' => $ref])->first() : null;
        $found  = $byCode ?? $byRef;

        $problem = match (true) {
            $found === null && ($ref === null || ! isset($group['code'])) => 'Bộ chuẩn mới cần mã tham chiếu và mã nhóm.',
            $found === null && $domain === null && ! isset($group['name']) => 'Nhóm mới cần tên nhóm.',
            $found === null && ! isset($row['name'], $row['definition'])   => 'Bộ chuẩn mới cần tên và định nghĩa.',
            ($found?->trashed() ?? false) || ($domain?->trashed() ?? false) => 'Bộ chuẩn hoặc nhóm này đã bị xóa khỏi hệ thống.',
            ($found?->owner_org_id ?? $domain?->owner_org_id) !== null      => 'Bộ chuẩn hoặc nhóm này là của riêng một tổ chức, không sửa bằng file được.',
            $byCode && $ref !== null && $byCode->code !== $ref              => "Mã bất biến {$code} đang ứng với mã tham chiếu {$byCode->code}, không phải {$ref}.",
            $byCode && isset($group['code']) && $byCode->domain->code !== $group['code'] => "Bộ chuẩn này đang thuộc nhóm {$byCode->domain->code}, không phải {$group['code']}.",
            $byCode === null && $byRef && $code !== null                    => "Mã tham chiếu {$ref} đang ứng với mã bất biến {$byRef->open_code}, không phải {$code}.",
            default => null,
        };
        if ($problem !== null) {
            $this->report->error($where, $problem);

            return null;
        }
        if ($domain && isset($group['name']) && $domain->name !== $group['name']) {
            $warning = "Nhóm {$domain->code} đang có tên \"{$domain->name}\", giữ nguyên tên này.";
            in_array($warning, $this->report->warnings, true) || $this->report->warnings[] = $warning;
        }
        if ($found) {
            return $found;
        }

        $domain ??= CompetencyDomain::create($group);
        $texts    = $this->texts($row, self::STANDARD, $where, report: false);
        if (! isset($texts['name'], $texts['definition'])) {
            $this->report->error($where, 'Bộ chuẩn mới cần tên và định nghĩa.');

            return null;
        }

        return $domain->competencies()->create(['open_code' => $code, 'code' => $ref] + array_intersect_key($texts, array_flip(['name', 'definition', 'scope_and_exclusion'])));
    }

    private function standard(CompetencyFramework $framework, Competency $competency, array $row, string $where, int &$order): void
    {
        $link    = $framework->frameworkCompetencies()->whereRelation('competencyVersion', 'competency_id', $competency->id)->with('competencyVersion')->first();
        $current = $link?->competencyVersion ?? $competency->versions()->reorder()->latest('created_at')->latest('id')->first();
        $before  = $current ? FrameworkContent::standard($current) : null;
        $after   = $this->desired($competency, $before, $row, $where);
        $title   = "{$competency->code} {$after['name']}";

        if ($current === null) {
            $version = $competency->versions()->create(['version_number' => $this->nextNumber($competency), 'status' => 'draft'] + array_intersect_key($after, self::STANDARD));
        } elseif ($before != $after) {
            $shared  = $current->status !== 'draft' || $current->frameworkCompetencies()->where('framework_version_id', '!=', $framework->id)->exists();
            $version = $shared ? $this->duplicate($current, $competency) : $current;
        } else {
            $version = $current;
        }
        if ($before != $after) {
            $this->apply($version, $after);
            if ($competency->versions()->count() === 1) {
                $competency->update(array_intersect_key($after, array_flip(['name', 'definition', 'scope_and_exclusion'])));
            }
        }

        $settings = $this->settings($row, $version, $link?->requiredLevel()->value('level_code'), $where);
        $changes  = $before === null ? [] : $this->difference($before, $after);
        if ($link === null) {
            $framework->frameworkCompetencies()->create(['competency_version_id' => $version->id, 'sort_order' => ++$order] + $settings);
            $this->report->created++;
            $this->report->changes[] = "Thêm {$title}: " . count($after['skills']) . ' kỹ năng, ' . $this->criteriaCount($after) . ' tiêu chí.' . ($changes ? ' Khác bản đang lưu: ' . implode('; ', $changes) . '.' : '');

            return;
        }
        $link->fill(['competency_version_id' => $version->id] + $settings);
        // Nhân bản làm đổi mã dòng cấp độ, nhưng cấp độ yêu cầu vẫn vậy thì không tính là thay đổi.
        $dirty = array_diff(array_keys($link->getDirty()), ['competency_version_id', ...(array_key_exists('required_level_id', $settings) && ! isset($row['required_level']) ? ['required_level_id'] : [])]);
        $link->save();
        if ($dirty) {
            $changes[] = 'sửa ' . $this->labels($dirty);
        }
        if ($changes) {
            $this->report->updated++;
            $this->report->changes[] = "Sửa {$title}: " . implode('; ', $changes) . '.';
        } else {
            $this->report->unchanged++;
        }
    }

    /** Nội dung sau khi áp file lên nội dung đang có, cùng cấu trúc với FrameworkContent::standard(). */
    private function desired(Competency $competency, ?array $before, array $row, string $where): array
    {
        $after = [
            'code' => $competency->open_code, 'ref_code' => $competency->code, 'group' => ['code' => $competency->domain->code, 'name' => $competency->domain->name],
            ...$this->texts($row, self::STANDARD, $where) + ($before === null ? array_fill_keys(array_keys(self::STANDARD), null) : array_intersect_key($before, self::STANDARD)),
        ];

        $levels = array_column($before['levels'] ?? [], null, 'level');
        foreach (ProficiencyScale::cases() as $scale) {
            $before === null && $levels[$scale->code()] = ['level' => $scale->code()] + $scale->defaults();
        }
        foreach ($this->items($row, 'levels', $where) ?? [] as $i => $item) {
            $at = $this->where($item, "{$where}, cấp độ thứ " . ($i + 1));
            $this->keys($item, ['level', 'behavior', 'autonomy'], $at);
            if ($code = $this->level($item, $at)) {
                $levels[$code] = $this->texts($item, ['behavior' => 5000, 'autonomy' => 5000], $at) + ($levels[$code] ?? ['level' => $code] + ProficiencyScale::from((int) $code[1])->defaults());
            }
        }
        ksort($levels);
        $after['levels'] = array_values($levels);

        $after['criteria'] = $this->criteria($row, $levels, $where) ?? $before['criteria'] ?? [];
        $after['skills']   = $this->skills($competency, $row, $before['skills'] ?? [], $levels, $where) ?? $before['skills'] ?? [];

        return $after;
    }

    /** @return list<array>|null null = file không nói gì về kỹ năng của Bộ chuẩn này */
    private function skills(Competency $competency, array $row, array $before, array $levels, string $where): ?array
    {
        $items = $this->items($row, 'skills', $where);
        if ($items === null) {
            return null;
        }
        $before = array_column($before, null, 'code');
        $after  = $refs = [];
        foreach ($items as $i => $item) {
            $at = $this->where($item, "{$where}, kỹ năng thứ " . ($i + 1));
            $this->keys($item, ['code', 'ref_code', ...array_keys(self::SKILL), 'criteria'], $at);
            $skill = $this->skill($competency, $item, $at);
            if ($skill === null) {
                continue;
            }
            if (isset($after[$skill->open_code])) {
                $this->report->error($at, 'Kỹ năng bị lặp trong Bộ chuẩn.');

                continue;
            }
            $old  = $before[$skill->open_code] ?? null;
            $data = $this->texts($item, self::SKILL, $at) + ['name' => $old['name'] ?? null, 'definition' => $old['definition'] ?? null, 'replaced_by_code' => $old['replaced_by_code'] ?? null];
            if ($data['name'] === null) {
                $this->report->error($at, 'Thiếu tên kỹ năng.');

                continue;
            }
            $refs[$skill->ref_code ?? ''] = $skill->open_code;
            $after[$skill->open_code] = ['code' => $skill->open_code, 'ref_code' => $skill->ref_code, ...$data, 'criteria' => $this->criteria($item, $levels, $at) ?? $old['criteria'] ?? []];
        }

        // Mã thay thế ghi bằng mã tham chiếu trong cùng Bộ chuẩn thì đổi sang mã bất biến.
        return array_values(array_map(fn ($skill) => ['replaced_by_code' => $refs[$skill['replaced_by_code'] ?? ''] ?? $skill['replaced_by_code']] + $skill, $after));
    }

    private function skill(Competency $competency, array $item, string $where): ?Skill
    {
        ['code' => $code, 'ref_code' => $ref] = $this->texts($item, ['code' => 20, 'ref_code' => 50], $where) + ['code' => null, 'ref_code' => null];
        $byCode  = $code === null ? null : Skill::where('open_code', $code)->first();
        $byRef   = $ref === null ? null : Skill::where(['competency_id' => $competency->id, 'ref_code' => $ref])->first();
        $problem = match (true) {
            $code === null && $ref === null                                => 'Kỹ năng cần mã bất biến hoặc mã tham chiếu.',
            $code !== null && ! OpenCode::isValid(OpenCode::SKILL, $code)  => "Mã bất biến \"{$code}\" sai dạng. Bỏ trống nếu là kỹ năng mới, hệ thống tự cấp mã.",
            $byCode && $byCode->competency_id !== $competency->id          => "Kỹ năng {$code} đang thuộc Bộ chuẩn khác.",
            $byCode && $ref !== null && $byCode->ref_code !== $ref         => "Mã bất biến {$code} đang ứng với mã tham chiếu " . ($byCode->ref_code ?? '(trống)') . ", không phải {$ref}.",
            $byCode === null && $byRef && $code !== null                   => "Mã tham chiếu {$ref} đang ứng với mã bất biến {$byRef->open_code}, không phải {$code}.",
            default => null,
        };
        if ($problem !== null) {
            $this->report->error($where, $problem);

            return null;
        }

        return $byCode ?? $byRef ?? $competency->skills()->create(['open_code' => $code, 'ref_code' => $ref]);
    }

    /** @return list<array>|null null = file không nói gì về tiêu chí */
    private function criteria(array $row, array $levels, string $where): ?array
    {
        $items = $this->items($row, 'criteria', $where);
        if ($items === null) {
            return null;
        }
        $criteria = [];
        foreach ($items as $i => $item) {
            $at = $this->where($item, "{$where}, tiêu chí thứ " . ($i + 1));
            $this->keys($item, ['level', 'name', 'description', 'is_critical'], $at);
            $level = $this->level($item, $at);
            $data  = $this->texts($item, ['name' => 255, 'description' => 5000], $at) + ['name' => null, 'description' => null];
            if ($data['description'] === null) {
                $this->report->error($at, 'Thiếu nội dung tiêu chí.');
            } elseif ($level !== null && ! isset($levels[$level])) {
                $this->report->error($at, "Bộ chuẩn chưa có cấp độ {$level}.");
            } elseif ($level !== null) {
                $key = $level . '|' . $data['description'];
                isset($criteria[$key]) && $this->report->error($at, 'Tiêu chí bị lặp.');
                $criteria[$key] = ['level' => $level, 'name' => $data['name'], 'description' => $data['description'], 'is_critical' => $this->boolean($item, 'is_critical', $at) ?? false];
            }
        }
        $criteria = array_values($criteria);
        usort($criteria, fn ($a, $b) => $a['level'] <=> $b['level']); // cùng cấp độ thì giữ thứ tự trong file

        return $criteria;
    }

    private function settings(array $row, CompetencyVersion $version, ?string $currentLevel, string $where): array
    {
        $settings = [];
        $level    = isset($row['required_level']) && $row['required_level'] !== '' ? $this->level(['level' => $row['required_level']], $where) : $currentLevel;
        if ($level !== null) {
            $settings['required_level_id'] = $version->proficiencyLevels()->where('level_code', $level)->value('id');
            $settings['required_level_id'] ?? $this->report->error($where, "Bộ chuẩn chưa có cấp độ {$level}.");
        }
        if (($mandatory = $this->boolean($row, 'is_mandatory', $where)) !== null) {
            $settings['is_mandatory'] = $mandatory;
        }
        if (isset($row['weight']) && $row['weight'] !== '') {
            is_numeric($row['weight']) && $row['weight'] >= 0 && $row['weight'] < 1000
                ? $settings['weight'] = round((float) $row['weight'], 2)
                : $this->report->error($where, 'Trọng số phải là số từ 0 đến 999,99, dùng dấu chấm thập phân.');
        }

        return $settings;
    }

    private function apply(CompetencyVersion $version, array $after): void
    {
        $version->update(array_intersect_key($after, self::STANDARD));
        $levels = [];
        foreach ($after['levels'] as $level) {
            $levels[$level['level']] = $version->proficiencyLevels()->updateOrCreate(['level_value' => (int) $level['level'][1]], [
                'level_code' => $level['level'], 'general_behavior' => $level['behavior'], 'autonomy_responsibility' => $level['autonomy'],
            ]);
        }

        $kept = [];
        foreach ($after['skills'] as $i => $skill) {
            $kept[] = $row = SkillVersion::updateOrCreate(
                ['competency_version_id' => $version->id, 'skill_id' => Skill::where('open_code', $skill['code'])->value('id')],
                array_intersect_key($skill, self::SKILL) + ['sort_order' => $i + 1],
            );
            $this->applyCriteria($levels, $row->id, $skill['criteria']);
        }
        $this->applyCriteria($levels, null, $after['criteria']);

        $removed = SkillVersion::where('competency_version_id', $version->id)->whereNotIn('id', array_column($kept, 'id'))->get();
        foreach ($removed as $row) {
            $row->criteria()->delete();
            $row->delete();
        }
    }

    /** Tiêu chí còn nguyên nội dung giữ nguyên dòng cũ, vì minh chứng có thể đang trỏ vào. @param array<string, ProficiencyLevel> $levels */
    private function applyCriteria(array $levels, ?string $skillVersionId, array $criteria): void
    {
        $existing = Criterion::whereIn('proficiency_level_id', array_map(fn ($level) => $level->id, $levels))->where('skill_version_id', $skillVersionId)->get()
            ->keyBy(fn (Criterion $row) => $row->proficiency_level_id . '|' . $row->description);
        $order = [];
        foreach ($criteria as $item) {
            $level = $levels[$item['level']];
            $row   = $existing->pull("{$level->id}|{$item['description']}") ?? new Criterion(['proficiency_level_id' => $level->id, 'skill_version_id' => $skillVersionId, 'description' => $item['description']]);
            $row->fill(['name' => $item['name'], 'is_critical' => $item['is_critical'], 'sort_order' => $order[$level->id] = ($order[$level->id] ?? 0) + 1])->save();
        }
        $existing->each->delete();
    }

    /** Nhân bản phiên bản Bộ chuẩn kèm cấp độ, kỹ năng, tiêu chí. */
    private function duplicate(CompetencyVersion $source, Competency $competency): CompetencyVersion
    {
        $copy = $source->replicate(['effective_from', 'effective_to']);
        $copy->unsetRelations()->fill(['version_number' => $this->nextNumber($competency), 'status' => 'draft'])->save();

        $skills = [];
        foreach ($source->skillVersions()->get() as $skill) {
            $skills[$skill->id] = tap($skill->replicate()->fill(['competency_version_id' => $copy->id]))->save()->id;
        }
        foreach ($source->proficiencyLevels()->with('criteria.baselineEvidenceRules')->get() as $level) {
            $newLevel = tap($level->replicate()->unsetRelations()->fill(['competency_version_id' => $copy->id]))->save();
            foreach ($level->criteria as $criterion) {
                $newCriterion = tap($criterion->replicate()->unsetRelations()->fill(['proficiency_level_id' => $newLevel->id, 'skill_version_id' => $skills[$criterion->skill_version_id] ?? null]))->save();
                foreach ($criterion->baselineEvidenceRules as $rule) {
                    $rule->replicate()->fill(['criterion_id' => $newCriterion->id])->save();
                }
            }
        }

        return $copy;
    }

    private function nextNumber(Competency $competency): string
    {
        $used = $competency->versions()->withTrashed()->pluck('version_number')->all();
        for ($n = count($used) + 1; in_array("{$n}.0", $used, true); $n++);

        return "{$n}.0";
    }

    /** Mã thay thế phải là kỹ năng còn dùng trong chính khung này. */
    private function checkReplacements(CompetencyFramework $framework): void
    {
        $skills = SkillVersion::with('skill')->whereIn('competency_version_id', $framework->frameworkCompetencies()->select('competency_version_id'))->get()->keyBy(fn ($row) => $row->skill->open_code);
        foreach ($skills as $code => $row) {
            if ($row->replaced_by_code === null) {
                continue;
            }
            $target  = $skills->get($row->replaced_by_code);
            $problem = match (true) {
                $target === null                   => "Mã thay thế \"{$row->replaced_by_code}\" không phải kỹ năng nào trong khung.",
                $row->replaced_by_code === $code   => 'Kỹ năng không thể thay thế chính nó.',
                $target->replaced_by_code !== null => "Kỹ năng thay thế {$row->replaced_by_code} cũng đã bị thay thế. Hãy trỏ thẳng tới kỹ năng đang dùng.",
                default                            => null,
            };
            $problem && $this->report->error('Kỹ năng ' . ($row->skill->ref_code ?? $code), $problem);
        }
    }

    /** Phiên bản mới bỏ bớt Bộ chuẩn hoặc kỹ năng so với bản đang hiệu lực thì báo cho người nạp biết. */
    private function comparePrevious(CompetencyFramework $framework): void
    {
        $previous = CompetencyFramework::where('code', $framework->code)->where('status', CompetencyFrameworkStatus::Active)->latest('effective_from')->first();
        if ($previous === null) {
            return;
        }
        $standards = fn ($item) => $item->competencyVersions()->pluck('competency_id')->all();
        $skills    = fn ($item) => SkillVersion::whereIn('competency_version_id', $item->frameworkCompetencies()->select('competency_version_id'))->pluck('skill_id')->all();
        if ($lost = count(array_diff($standards($previous), $standards($framework)))) {
            $this->report->warnings[] = "Bản {$previous->version} đang hiệu lực có {$lost} Bộ chuẩn không có trong bản nháp này.";
        }
        if ($lost = count(array_diff($skills($previous), $skills($framework)))) {
            $this->report->warnings[] = "Có {$lost} kỹ năng của bản {$previous->version} không còn trong bản nháp này. Nên giữ lại và ghi mã thay thế (replaced_by_code) để nơi đang dùng mã cũ tra được.";
        }
    }

    /** @return list<string> */
    private function difference(array $before, array $after): array
    {
        $out    = [];
        $fields = array_filter([...array_keys(self::STANDARD), 'levels'], fn ($field) => $before[$field] != $after[$field]);
        $fields && $out[] = 'sửa ' . $this->labels($fields);

        [$old, $new] = [array_column($before['skills'], null, 'code'), array_column($after['skills'], null, 'code')];
        if ($added = array_diff_key($new, $old)) {
            $out[] = 'thêm kỹ năng ' . implode(', ', array_column($added, 'name'));
        }
        if ($removed = array_diff_key($old, $new)) {
            $out[] = 'GỠ kỹ năng ' . implode(', ', array_column($removed, 'name'));
        }
        $edited = array_filter(array_intersect_key($new, $old), fn ($skill) => array_diff_key($skill, ['criteria' => 1]) != array_diff_key($old[$skill['code']], ['criteria' => 1]));
        $edited && $out[] = 'sửa kỹ năng ' . implode(', ', array_column($edited, 'name'));

        $keys = fn (array $content) => array_merge(...array_map(
            fn ($group) => array_map(fn ($c) => json_encode([$group['code'], $c]), $group['criteria']), [['code' => ''] + $content, ...$content['skills']],
        ));
        [$old, $new] = [$keys($before), $keys($after)];
        if ($n = count(array_diff($new, $old))) {
            $out[] = "thêm hoặc sửa {$n} tiêu chí";
        }
        if ($n = count(array_diff($old, $new))) {
            $out[] = "GỠ hoặc thay {$n} tiêu chí";
        }

        return $out ?: ($before != $after ? ['đổi thứ tự'] : []);
    }

    private function criteriaCount(array $content): int
    {
        return count($content['criteria']) + array_sum(array_map(fn ($skill) => count($skill['criteria']), $content['skills']));
    }

    private function labels(array $fields): string
    {
        return implode(', ', array_map(fn ($field) => self::LABELS[$field] ?? $field, $fields));
    }

    private function where(mixed $row, string $label): string
    {
        return is_array($row) && isset($row['_line']) ? "Dòng {$row['_line']}" : $label;
    }

    /** Tên trường gõ sai mà bỏ qua thì mất dữ liệu mà không ai biết. */
    private function keys(array $row, array $allowed, string $where): void
    {
        if ($unknown = array_diff(array_map('strval', array_keys($row)), [...$allowed, '_line', '_errors'])) {
            $this->report->error($where, 'Trường không nhận ra: ' . implode(', ', array_slice($unknown, 0, 5)) . '.');
        }
    }

    /** @param array<string, int> $fields tên trường => độ dài tối đa. @return array<string, string> chỉ gồm trường có giá trị */
    private function texts(array $row, array $fields, string $where, bool $report = true): array
    {
        $out = [];
        foreach ($fields as $field => $max) {
            $value = $row[$field] ?? null;
            if (is_string($value) || is_int($value) || is_float($value)) {
                $value = trim((string) $value);
                if (mb_strlen($value) > $max) {
                    $report && $this->report->error($where, "{$field} dài quá {$max} ký tự.");
                    $value = mb_substr($value, 0, $max);
                }
                $value === '' || $out[$field] = $value;
            } elseif ($value !== null && $report) {
                $this->report->error($where, "{$field} phải là chữ.");
            }
        }

        return $out;
    }

    /** @return list<array>|null */
    private function items(array $row, string $field, string $where): ?array
    {
        $items = $row[$field] ?? null;
        if ($items === null) {
            return null;
        }
        if (! is_array($items) || ! array_is_list($items) || array_filter($items, fn ($item) => ! is_array($item))) {
            $this->report->error($where, "{$field} phải là một danh sách.");

            return null;
        }

        return $items;
    }

    private function level(array $row, string $where): ?string
    {
        if (in_array($row['level'] ?? null, ProficiencyScale::codes(), true)) {
            return $row['level'];
        }
        $this->report->error($where, 'Cấp độ phải là một trong: ' . implode(', ', ProficiencyScale::codes()) . '.');

        return null;
    }

    private function boolean(array $row, string $field, string $where): ?bool
    {
        $value = $row[$field] ?? '';
        if ($value === '') {
            return null;
        }
        if (in_array($value, [true, false, 1, 0, '1', '0'], true)) {
            return (bool) (int) $value;
        }
        $this->report->error($where, "{$field} chỉ nhận 1 hoặc 0.");

        return null;
    }
}

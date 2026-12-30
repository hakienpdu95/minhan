<?php

namespace Modules\RoleProfile\Support;

use Modules\RoleProfile\Enums\RequirementLevel;
use Modules\RoleProfile\Enums\RequirementType;
use Modules\RoleProfile\Models\RoleProfile;

/** So hai nội dung của ProfileContent. Bỏ qua id, thời điểm, người xác nhận và khác biệt chỉ ở khoảng trắng. */
final class ProfileChanges
{
    /**
     * @return array<string, list<array{kind: 'added'|'changed'|'removed', name: string, fields: list<array{label: string, old: string, new: string}>}>> chỉ gồm phần có thay đổi
     */
    public static function between(array $old, array $new): array
    {
        return array_filter([
            'Thông tin chung'   => self::fields(self::general($old), self::general($new)),
            'Nhiệm vụ'          => self::items(self::pairTasks($old['tasks'], $new['tasks']), fn ($task) => $task['name'], fn ($task) => [
                'Tên' => $task['name'], 'Nội dung' => $task['description'], 'Kết quả đầu ra' => $task['expected_output'], 'Tiêu chí đánh giá' => $task['evaluation_criteria'],
            ]),
            'Năng lực'          => self::items(self::pair($old['competencies'], $new['competencies'], [fn ($item) => $item['id'], fn ($item) => self::clean($item['name'])]), fn ($item) => $item['name'], fn ($item) => [
                'Tên' => $item['name'], 'Mức cần đạt' => $item['levels'], 'Tính chất' => $item['is_mandatory'] ? 'Bắt buộc' : 'Bổ trợ',
            ], ['Mức cần đạt', 'Tính chất']),
            'Điều kiện đầu vào' => self::items(self::pairRequirements(self::withBase($old['requirements']), self::withBase($new['requirements'])), fn ($item) => RequirementType::from($item['type'])->label() . ': ' . $item['summary'], fn ($item) => [
                'Nội dung' => $item['summary'], 'Mức độ' => RequirementLevel::from($item['level'])->label(), 'Thay cho điều kiện' => $item['base'], 'Căn cứ' => $item['note'],
            ], ['Mức độ', 'Thay cho điều kiện']),
        ]);
    }

    private static function general(array $content): array
    {
        return [
            'Tên vị trí'           => $content['position']['name'],
            'Mã vị trí'            => $content['position']['code'],
            'Tổ chức'              => $content['organization']['name'],
            'Khung năng lực'       => implode("\n", array_map(fn ($item) => "{$item['name']} {$item['version']}", $content['frameworks'])) ?: $content['framework_code'],
            'Phạm vi trách nhiệm'  => $content['responsibility_scope'],
        ] + collect(RoleProfile::SECTIONS)->mapWithKeys(fn ($label, $key) => [$label => $content['job_description'][$key] ?? null])->all()
          + ['Văn bản nguồn' => $content['source_reference']];
    }

    /** Mỗi trường khác nhau là một mục: trước trống là thêm, sau trống là bỏ. */
    private static function fields(array $old, array $new): array
    {
        return array_map(fn ($field) => [
            'kind'   => match ('') { $field['old'] => 'added', $field['new'] => 'removed', default => 'changed' },
            'name'   => $field['label'],
            'fields' => [$field],
        ], self::different($old, $new));
    }

    /**
     * @param list<array{0: ?array, 1: ?array}> $pairs
     * @param list<string> $brief trường nêu kèm khi thêm hoặc bỏ cả mục
     */
    private static function items(array $pairs, callable $name, callable $fields, array $brief = []): array
    {
        $changes = [];
        foreach ($pairs as [$old, $new]) {
            $item   = $new ?? $old;
            $before = $old ? array_map(self::clean(...), $fields($old)) : [];
            $after  = $new ? array_map(self::clean(...), $fields($new)) : [];
            if ($old && $new) {
                $found = self::different($before, $after);
            } else {
                $found = self::different(array_intersect_key($before, array_flip($brief)), array_intersect_key($after, array_flip($brief)));
            }
            if (! $old || ! $new || $found) {
                $changes[] = ['kind' => ! $old ? 'added' : (! $new ? 'removed' : 'changed'), 'name' => self::clean($name($item)), 'fields' => $found];
            }
        }
        // Thêm và sửa theo thứ tự của bản mới, phần bị bỏ xếp cuối.
        usort($changes, fn ($a, $b) => ($a['kind'] === 'removed') <=> ($b['kind'] === 'removed'));

        return $changes;
    }

    private static function different(array $old, array $new): array
    {
        $found = [];
        foreach ($new + $old as $label => $_) {
            [$before, $after] = [self::clean($old[$label] ?? null), self::clean($new[$label] ?? null)];
            if ($before !== $after) {
                $found[] = ['label' => $label, 'old' => $before, 'new' => $after];
            }
        }

        return $found;
    }

    /** Ô nhập trên web gửi xuống dòng kiểu \r\n, văn bản nạp từ file thì \n. */
    private static function clean(?string $text): string
    {
        return trim(preg_replace(['/\r\n?/', '/[ \t\x{00A0}]+/u', '/ ?\n ?/'], ["\n", ' ', "\n"], (string) $text));
    }

    /**
     * Nhiệm vụ không có mã chung giữa hai phiên bản: ghép theo số thứ tự (bản mới chép nguyên số, nhiệm vụ thêm tay thì không có số), rồi tên, rồi nội dung.
     */
    private static function pairTasks(array $old, array $new): array
    {
        $body = fn ($task) => self::clean("{$task['description']}\n{$task['expected_output']}\n{$task['evaluation_criteria']}") ?: null;

        return self::pair($old, $new, [fn ($task) => $task['order_column'], fn ($task) => self::clean($task['name']), $body]);
    }

    /** Điều kiện không sửa được tại chỗ, đổi là xóa rồi nhập lại; trình độ và kinh nghiệm mỗi bên còn đúng một dòng thì coi là sửa. */
    private static function pairRequirements(array $old, array $new): array
    {
        $single = fn ($items) => fn ($item) => in_array($item['type'], ['education', 'experience'], true) && $item['level'] !== 'equivalent'
            && collect($items)->where('type', $item['type'])->where('level', '!=', 'equivalent')->count() === 1 ? $item['type'] : null;
        $key = fn ($item) => "{$item['type']}|{$item['summary']}|{$item['base']}";

        return self::pair($old, $new, [$key, [$single($old), $single($new)]]);
    }

    /** Điều kiện tương đương ghi kèm điều kiện gốc nó thay thế. */
    private static function withBase(array $items): array
    {
        $names = array_column($items, 'summary', 'id');

        return array_map(fn ($item) => $item + ['base' => $item['alternative_of_id'] ? $names[$item['alternative_of_id']] ?? '' : ''], $items);
    }

    /**
     * Ghép từng cặp theo lần lượt các khóa; khóa null thì không ghép. Còn lại là thêm hoặc bỏ.
     *
     * @param list<callable|array{0: callable, 1: callable}> $keys
     * @return list<array{0: ?array, 1: ?array}> theo thứ tự của bản mới, rồi tới phần chỉ có ở bản cũ
     */
    private static function pair(array $old, array $new, array $keys): array
    {
        $matched = [];
        foreach ($keys as $key) {
            [$ofOld, $ofNew] = is_array($key) ? $key : [$key, $key];
            foreach ($new as $n => $item) {
                if (isset($matched[$n]) || ($wanted = $ofNew($item)) === null) {
                    continue;
                }
                $o = array_find_key($old, fn ($other, $o) => ! in_array($o, $matched, true) && $ofOld($other) === $wanted);
                if ($o !== null) {
                    $matched[$n] = $o;
                }
            }
        }
        $pairs = array_map(fn ($n) => [isset($matched[$n]) ? $old[$matched[$n]] : null, $new[$n]], array_keys($new));

        return [...$pairs, ...array_map(fn ($item) => [$item, null], array_values(array_diff_key($old, array_flip($matched))))];
    }
}

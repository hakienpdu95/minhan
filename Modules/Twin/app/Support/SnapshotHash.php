<?php

namespace Modules\Twin\Support;

use Illuminate\Support\Collection;
use Modules\Twin\Models\TwinSnapshot;
use Modules\Twin\Models\TwinSnapshotInput;

/**
 * Mã băm của một bản chụp. Kiểu 1 (cũ) chỉ gồm danh sách đầu vào, không phát hiện được điểm bị sửa.
 * Kiểu 2 gồm cả điểm, cấp độ, độ tin cậy, trọng số, cảnh báo và mã băm của bản trước, nên sửa một bản là lộ cả chuỗi phía sau.
 */
final class SnapshotHash
{
    public const VERSION = 2;

    /** @param Collection<int, TwinSnapshotInput> $inputs */
    public static function of(TwinSnapshot $snapshot, Collection $inputs, ?string $previousHash): string
    {
        if ($snapshot->hash_version === 1) {
            return hash('sha256', implode('|', [$snapshot->state_node_id, ...$inputs->pluck('reference_id')->sort()->values()->all(), $snapshot->scoring_rule_version_id]));
        }

        return hash('sha256', json_encode([$snapshot->state_node_id, $snapshot->version_number, $snapshot->trigger_event_id, $previousHash, self::content($snapshot, $inputs)], JSON_THROW_ON_ERROR));
    }

    /**
     * Nội dung chấm điểm, không kể số phiên bản: hai bản giống nhau ở đây thì không cần chụp thêm.
     *
     * @param Collection<int, TwinSnapshotInput> $inputs
     */
    public static function content(TwinSnapshot $snapshot, Collection $inputs): array
    {
        return [
            $snapshot->framework_version_id, $snapshot->scoring_rule_version_id, $snapshot->proficiency_level_id,
            $snapshot->numeric_score, $snapshot->confidence_level, $snapshot->has_invalidated_inputs,
            $inputs->map(fn (TwinSnapshotInput $input) => [$input->input_type, $input->reference_id, $input->contribution_weight])->sortBy(fn (array $input) => $input[1])->values()->all(),
        ];
    }
}

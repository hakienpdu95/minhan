<?php

namespace App\Support;

use App\Models\Person;
use Illuminate\Database\Eloquent\Builder;
use Modules\Appraisal\Support\CycleCandidates;

/**
 * Người của một đơn vị đang vướng ở đâu trước khi đánh giá được. Các bước nối tiếp nhau và mỗi người chỉ tính ở bước đầu tiên còn thiếu:
 * có vị trí, đồng ý, rồi nộp minh chứng. Cùng cách xếp với danh sách giao việc của đợt đánh giá (CycleCandidates).
 */
final class UnitPeople
{
    public const NO_POSITION = 'no_position';

    public const NO_CONSENT = 'no_consent';

    public const NO_EVIDENCE = 'no_evidence';

    public const NO_PROFILE = 'no_profile';

    public const NO_FRAMEWORK = 'no_framework';

    /** Trạng thái => tên bộ lọc. Hai trạng thái cuối do hồ sơ vị trí, chỉ mở từ trang đợt đánh giá. */
    public const LABELS = [
        self::NO_POSITION  => 'Chưa có vị trí',
        self::NO_CONSENT   => 'Chưa đồng ý Bản sao số',
        self::NO_EVIDENCE  => 'Chưa nộp minh chứng',
        self::NO_PROFILE   => 'Vị trí chưa có hồ sơ năng lực đang hiệu lực',
        self::NO_FRAMEWORK => 'Hồ sơ vị trí chưa có khung năng lực đang hiệu lực',
    ];

    /** @return Builder<Person> */
    public static function query(string $unit, ?string $state = null): Builder
    {
        return match ($state) {
            null               => self::members($unit),
            self::NO_POSITION  => self::members($unit)->whereNull('persons.merged_into_person_id')
                ->whereDoesntHave('memberships', fn ($q) => $q->where('organization_id', $unit)->whereNotNull('position_id')->activeNow()),
            self::NO_CONSENT   => TwinConsent::missingHolders($unit),
            self::NO_EVIDENCE  => self::withoutEvidence($unit),
            default            => Person::query()->whereIn('persons.id', CycleCandidates::inUnit($unit)->where('stuckAt', $state)->pluck('id')),
        };
    }

    /** @return Builder<Person> */
    private static function members(string $unit): Builder
    {
        return Person::query()->whereHas('memberships', fn ($q) => $q->where('organization_id', $unit)->activeNow());
    }

    /** Đủ điều kiện nộp nhưng cả nhóm dòng đã gộp của người đó chưa có minh chứng nào tại đơn vị. */
    private static function withoutEvidence(string $unit): Builder
    {
        $missing = TwinConsent::missingHolders($unit)->select('persons.id');

        return TwinConsent::holders($unit)->whereNull('persons.merged_into_person_id')->whereNotIn('persons.id', $missing)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('evidences')->join('persons as owner', 'owner.id', '=', 'evidences.person_id')->whereNull('evidences.deleted_at')
                ->where('evidences.organization_id', $unit)->whereRaw('COALESCE(owner.merged_into_person_id, owner.id) = persons.id'));
    }
}

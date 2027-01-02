<?php

namespace App\Support;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Exceptions\ConsentMissing;
use App\Models\Consent;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Đồng ý cho dùng "Thông tin năng lực" vào Bản sao số. Luôn xét theo từng dòng hồ sơ đang giữ dữ liệu và từng đơn vị: đồng ý ở dòng này,
 * đơn vị này không lan sang dòng khác, đơn vị khác. Chính chủ xem dữ liệu của mình thì không cần qua đây.
 */
final class TwinConsent
{
    public const ROW_MISSING = 'Người này có một hồ sơ cũ đã gộp mà chưa đồng ý cho Bản sao số tại đơn vị này. Dữ liệu của hồ sơ cũ chưa dùng được cho tới khi ghi phiếu đồng ý cho chính hồ sơ đó.';

    public const MISSING = 'Người này chưa đồng ý cho đơn vị dùng thông tin năng lực vào Bản sao số, hoặc đã rút lại đồng ý.';

    /** Câu báo cho một hồ sơ cũ đã gộp, kèm ngày tạo để người ghi phiếu nhận ra đúng hồ sơ. */
    public static function rowMissing(string $personId): string
    {
        return self::ROW_MISSING . ' Hồ sơ cũ này tạo ngày ' . Person::whereKey($personId)->firstOrFail()->created_at->format('d/m/Y') . '.';
    }

    public static function allows(string $personId, string $organizationId): bool
    {
        return self::consents()->where('person_id', $personId)->where('organization_id', $organizationId)->exists();
    }

    public static function assert(string $personId, string $organizationId): void
    {
        if (! self::allows($personId, $organizationId)) {
            $isMergedRow = Person::whereKey($personId)->whereNotNull('merged_into_person_id')->exists();
            throw new ConsentMissing($isMergedRow ? self::rowMissing($personId) : self::MISSING, $personId, $organizationId);
        }
    }

    /** Xem nội dung: chính chủ luôn xem được, mọi người khác cần đồng ý, kể cả quản trị cao nhất đang mở truy cập khẩn cấp. */
    public static function assertReadable(?User $user, string $personId, string $organizationId): void
    {
        $user?->person?->owns($personId) || self::assert($personId, $organizationId);
    }

    /** Chỉ giữ các dòng có đồng ý; hai tham số cuối là tên cột chứa người và đơn vị của dữ liệu trong truy vấn. */
    public static function limit(Builder $query, string $personColumn, string $organizationColumn): Builder
    {
        return $query->whereExists(self::consents()->whereColumn('consents.person_id', $personColumn)->whereColumn('consents.organization_id', $organizationColumn));
    }

    /** Người đang giữ vị trí trong đơn vị mà chưa đồng ý: không nộp minh chứng, không chấm, không tổng hợp được. @return Builder<Person> */
    public static function missingHolders(string $organizationId): Builder
    {
        return self::holders($organizationId)->whereNotExists(self::consents()->whereColumn('consents.person_id', 'persons.id')->where('consents.organization_id', $organizationId));
    }

    /** Người đang giữ vị trí trong đơn vị. @return Builder<Person> */
    public static function holders(string $organizationId): Builder
    {
        return Person::query()->whereHas('memberships', fn ($q) => $q->where('organization_id', $organizationId)->whereNotNull('position_id')->activeNow());
    }

    /** Những người trong danh sách đã đồng ý tại đơn vị này. @return list<string> */
    public static function peopleIn(string $organizationId, iterable $personIds): array
    {
        return self::consents()->where('organization_id', $organizationId)->whereIn('person_id', $personIds)->distinct()->pluck('person_id')->all();
    }

    /** @return Builder<Consent> */
    private static function consents(): Builder
    {
        return Consent::query()->covering(DataCategory::Competency, ConsentPurpose::CompetencyTwin);
    }
}

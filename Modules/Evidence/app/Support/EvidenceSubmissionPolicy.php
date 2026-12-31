<?php

namespace Modules\Evidence\Support;

use App\Enums\PermissionEnum as P;
use App\Models\Person;
use App\Models\User;
use Modules\Organization\Models\OrganizationSetting;

/**
 * Ai được nộp minh chứng cho một người. Thiết lập theo tổ chức, mặc định chỉ chính chủ; "staff" cho người được xem minh chứng của người khác
 * nộp thay người đang thuộc tổ chức đó. Người nộp không bao giờ được tự xác minh.
 */
final class EvidenceSubmissionPolicy
{
    public const SETTING = 'evidence.submission_policy';

    public const OWNER = 'owner';

    public const STAFF = 'staff';

    public static function allows(?User $submitter, Person $owner, ?string $organizationId): bool
    {
        if ($submitter === null) {
            return false;
        }
        if ($submitter->person?->owns($owner->id)) {
            return true;
        }

        return self::staffMaySubmit($submitter) && $organizationId === $submitter->current_organization_id
            && Person::activeIn($organizationId)->whereKey($owner->id)->exists();
    }

    /** Đơn vị hiện tại cho cán bộ nộp thay, và người này đủ quyền. */
    public static function staffMaySubmit(User $submitter): bool
    {
        $organizationId = $submitter->current_organization_id;

        return $organizationId !== null && self::of($organizationId) === self::STAFF && $submitter->can(P::RESTRICTED_EVIDENCE_VIEW->value);
    }

    public static function of(string $organizationId): string
    {
        return OrganizationSetting::where('organization_id', $organizationId)->where('key', self::SETTING)->value('value') ?? self::OWNER;
    }
}

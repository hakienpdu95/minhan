<?php

namespace Modules\Evidence\Support;

use App\Enums\PermissionEnum as P;
use App\Models\Person;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Organization\Models\OrganizationSetting;

/**
 * Ai được nộp minh chứng cho một người. Thiết lập theo tổ chức, mặc định chỉ chính chủ; "staff" cho quản lý đơn vị và người được xem minh chứng
 * của người khác nộp thay người đang thuộc tổ chức đó. Người nộp không bao giờ được tự xác minh.
 */
final class EvidenceSubmissionPolicy
{
    public const SETTING = 'evidence.submission_policy';

    public const OWNER = 'owner';

    public const STAFF = 'staff';

    public const LABELS = [
        self::OWNER => ['Chỉ chính người lao động', 'Mỗi người tự đăng nhập và nộp. Người không có tài khoản thì chưa nộp được.'],
        self::STAFF => ['Người lao động, và quản lý hoặc chuyên gia nộp thay', 'Dùng khi có người không có tài khoản. Ai nộp thay thì không được xác minh minh chứng đó, phải nhờ người khác.'],
    ];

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

        return $organizationId !== null && self::of($organizationId) === self::STAFF
            && ($submitter->checkPermissionTo(P::EVIDENCE_SUBMIT_FOR->value) || $submitter->can(P::RESTRICTED_EVIDENCE_VIEW->value));
    }

    public static function of(string $organizationId): string
    {
        return OrganizationSetting::where('organization_id', $organizationId)->where('key', self::SETTING)->value('value') === self::STAFF ? self::STAFF : self::OWNER;
    }

    public static function set(string $organizationId, string $policy, User $actor): void
    {
        isset(self::LABELS[$policy]) || throw new DomainException('Cách nộp minh chứng không hợp lệ.');
        DB::transaction(function () use ($organizationId, $policy, $actor) {
            $from    = self::of($organizationId);
            $setting = OrganizationSetting::updateOrCreate(['organization_id' => $organizationId, 'key' => self::SETTING], ['value' => $policy, 'type' => 'string']);
            $from === $policy || ActivityLogger::record('evidence', 'submission_policy.changed', $setting, ['actor_id' => $actor->id, 'from' => $from, 'to' => $policy]);
        });
    }
}

<?php

namespace App\Support;

use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\Organization\Models\OrganizationSetting;

/** Đơn đào tạo gửi thẳng hay phải duyệt nội bộ. Đọc cài đặt của đơn vị trước, chưa đặt thì theo config('training.order_approval_mode'). */
final class OrderApproval
{
    public const SETTING = 'training_order.approval_mode';

    public const DIRECT = 'direct_send';

    public const REQUIRED = 'require_approval';

    public const LABELS = [self::DIRECT => 'Gửi thẳng cho cơ sở đào tạo', self::REQUIRED => 'Người khác trong đơn vị duyệt rồi mới gửi'];

    public static function of(string $organizationId): string
    {
        $mode = OrganizationSetting::where('organization_id', $organizationId)->where('key', self::SETTING)->value('value') ?? config('training.order_approval_mode');

        // Giá trị lạ thì chọn cách chặt hơn, không âm thầm gửi thẳng.
        return $mode === self::DIRECT ? self::DIRECT : self::REQUIRED;
    }

    public static function set(string $organizationId, string $mode, User $actor): void
    {
        isset(self::LABELS[$mode]) || throw new DomainException('Cách gửi đơn không hợp lệ.');
        DB::transaction(function () use ($organizationId, $mode, $actor) {
            $from    = self::of($organizationId);
            $setting = OrganizationSetting::updateOrCreate(['organization_id' => $organizationId, 'key' => self::SETTING], ['value' => $mode, 'type' => 'string']);
            $from === $mode || ActivityLogger::record('reporting', 'training_order.approval_mode_changed', $setting, ['actor_id' => $actor->id, 'from' => $from, 'to' => $mode]);
        });
    }
}

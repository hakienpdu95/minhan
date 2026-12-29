<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\PermissionEnum;
use App\Models\LaborProfile;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Gate;
use Modules\ActivityLog\Actions\WriteActivityLogAction;
use Modules\ActivityLog\Core\LogEntryBuilder;
use Modules\ActivityLog\Enums\LogLevel;

/**
 * Lối duy nhất để đọc dân tộc, khuyết tật của từng người: cần quyền, lý do, căn cứ còn hiệu lực, và luôn ghi nhật ký.
 * Super-admin cũng phải mở break-glass (xem SensitiveDataAccess).
 */
class SensitiveLaborDataReader
{
    /** @return array<string, mixed> chỉ gồm những trường còn căn cứ xử lý */
    public function read(LaborProfile $profile, User $user, string $reason, ?string $organizationId = null): array
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 255) {
            throw new DomainException('Phải nêu lý do xem dữ liệu nhạy cảm (10-255 ký tự).');
        }

        Gate::forUser($user)->authorize(PermissionEnum::LABOR_SENSITIVE_VIEW->value, $profile);

        $data = [];
        foreach (LaborProfile::SENSITIVE as $field => $category) {
            if ($profile->person->allows($category, ConsentPurpose::LaborStatistics, $organizationId)) {
                $data[$field] = $profile->{$field};
            }
        }

        // Không dùng ActivityLogger::log() vì nó nuốt lỗi: ở đây không ghi được nhật ký thì không được trả dữ liệu.
        WriteActivityLogAction::run(app(LogEntryBuilder::class)->build(
            'privacy', 'labor_profile.sensitive_viewed', $profile,
            ['actor_id' => $user->id, 'fields' => implode(',', array_keys($data))], LogLevel::Warning, null, $reason,
        ));

        return $data;
    }
}

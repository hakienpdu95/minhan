<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\ReportingPeriod;
use App\Models\User;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\ActivityLog\Core\ActivityLogger;

/** Lối ghi hồ sơ lao động dùng chung cho form và nạp file. */
class LaborProfileWriter
{
    /** Cùng một thông báo cho "không có người này" và "chưa đồng ý", để không dò được ai đang có trong hệ thống. */
    public function findPerson(string $nationalId, ?string $organizationId): Person
    {
        $person = PersonIdentifier::findPersonByValue($nationalId);

        if (! $person?->allows(DataCategory::LaborProfile, ConsentPurpose::LaborStatistics, $organizationId)) {
            throw new DomainException('Chưa có đồng ý còn hiệu lực cho số định danh này. Hãy ghi nhận phiếu đồng ý trước.');
        }

        return $person;
    }

    public function save(LaborProfile $profile, array $attributes, ?string $organizationId, ?User $actor = null): LaborProfile
    {
        return DB::transaction(function () use ($profile, $attributes, $organizationId, $actor) {
            // Khóa kỳ để không ghi lọt sau khi người khác vừa gửi duyệt.
            ReportingPeriod::whereKey($profile->period_id)->lockForUpdate()->firstOrFail()->assertEditable();

            $profile->fill($attributes);
            $person = Person::findOrFail($profile->person_id);
            foreach (['birth_year' => DataCategory::LaborProfile] + LaborProfile::SENSITIVE as $field => $category) {
                $needed = $category === DataCategory::LaborProfile || ($profile->isDirty($field) && $profile->{$field} !== null);
                if ($needed && ! $person->allows($category, ConsentPurpose::LaborStatistics, $organizationId)) {
                    throw new DomainException("Người lao động chưa đồng ý cho tổ chức này xử lý: {$category->label()}.");
                }
            }

            if (array_key_exists('gender', $attributes) && $person->gender !== $profile->gender) {
                // Giới tính là của người, không phải của kỳ; hồ sơ chỉ giữ bản chụp. Mọi dòng đã gộp phải giống nhau.
                Person::whereIn('id', $person->groupIds())->get()->each->update(['gender' => $profile->gender]);
            }

            $isNew = ! $profile->exists;
            $dirty = array_keys($profile->getDirty());
            if (! $isNew && $dirty === []) {
                return $profile;
            }

            $profile->entered_by = $actor?->id;
            try {
                $profile->save();
            } catch (UniqueConstraintViolationException) {
                throw new DomainException('Người này đã có hồ sơ trong kỳ.');
            }

            // Chỉ ghi tên trường, không ghi giá trị.
            ActivityLogger::record('privacy', $isNew ? 'labor_profile.created' : 'labor_profile.updated', $profile,
                ['actor_id' => $actor?->id, 'fields' => implode(',', $dirty)]);

            return $profile;
        });
    }
}

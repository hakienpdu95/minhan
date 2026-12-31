<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Exceptions\IdentityLookupException;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\User;
use App\Support\RealDataGate;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\ActivityLog\Core\ActivityLogger;
use Modules\ActivityLog\Enums\LogLevel;

/**
 * Gắn tài khoản mới vào người đã được điều tra trước đó, thay vì sinh thêm một dòng persons. Chỉ cán bộ có quyền, đã đối chiếu giấy tờ,
 * mới nhập số; số chỉ được băm trong bộ nhớ để so, không lưu và không ghi vào đâu.
 */
class AccountLinker
{
    private const ATTEMPTS = 20;

    private const WINDOW_SECONDS = 3600;

    /** null = chưa có ai mang số này trong phạm vi được tra; cứ tạo tài khoản như thường. */
    public function find(#[\SensitiveParameter] string $nationalId, ?string $organizationId, string $fullName, User $actor): ?Person
    {
        $key = "identity-lookup:{$actor->id}";
        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS)) {
            throw new IdentityLookupException('Bạn đã tra số định danh quá nhiều lần. Thử lại sau một giờ.');
        }
        RateLimiter::hit($key, self::WINDOW_SECONDS);
        try {
            RealDataGate::assertAllowed(RealDataGate::isSynthetic($nationalId));
        } catch (DomainException $e) {
            throw new IdentityLookupException($e->getMessage());
        }

        $person = PersonIdentifier::findPersonByValue($nationalId);
        // Ngoài phạm vi thì trả lời như không có, để không dò được ai đang có trong hệ thống. Nhật ký vẫn ghi là không khớp.
        if ($person !== null && ! $this->inScope($person, $organizationId)) {
            $person = null;
        }
        $problem = match (true) {
            $person === null           => null,
            $person->user_id !== null  => 'Người mang số định danh này đã có tài khoản khác.',
            Str::lower(Str::squish($person->full_name)) !== Str::lower(Str::squish($fullName)) => 'Số định danh này thuộc hồ sơ có họ tên khác. Kiểm tra lại giấy tờ.',
            default                    => null,
        };
        DB::transaction(fn () => ActivityLogger::record('privacy', 'identity.lookup', $person, ['actor_id' => $actor->id, 'matched' => $person !== null, 'usable' => $problem === null && $person !== null,
            'organization_id' => $organizationId], LogLevel::Warning));
        $problem === null || throw new IdentityLookupException($problem);

        return $person;
    }

    /** Gọi trong giao dịch tạo tài khoản. */
    public function attach(Person $person, User $user, User $actor): void
    {
        $fresh = Person::whereKey($person->id)->lockForUpdate()->firstOrFail();
        if ($fresh->user_id !== null || $fresh->merged_into_person_id !== null) {
            throw new IdentityLookupException('Hồ sơ của người này vừa thay đổi. Hãy thử lại.');
        }
        $fresh->update(['user_id' => $user->id]);
        ActivityLogger::record('privacy', 'identity.linked', $fresh, ['actor_id' => $actor->id, 'user_id' => $user->id], LogLevel::Warning);
    }

    /** Chỉ người đã đồng ý cho tổ chức này dùng số định danh, hoặc đang thuộc tổ chức này. */
    private function inScope(Person $person, ?string $organizationId): bool
    {
        if ($organizationId === null) {
            return false;
        }

        return Person::activeIn($organizationId)->whereKey($person->id)->exists()
            || Person::whereIn('id', $person->groupIds())->whereHas('consents', fn ($q) => $q->covering(DataCategory::NationalId, ConsentPurpose::LaborStatistics, $organizationId))->exists();
    }
}

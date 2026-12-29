<?php

namespace App\Services;

use App\Enums\ConsentPurpose;
use App\Enums\DataCategory;
use App\Models\Consent;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Models\User;
use App\Shared\Tenancy\Models\Organization;
use App\Support\RealDataGate;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cán bộ ghi nhận phiếu đồng ý giấy cho người không có tài khoản; tạo hồ sơ người đó nếu chưa có. */
class PaperConsentRecorder
{
    /** @param  list<DataCategory>  $categories  luôn phải gồm số định danh, vì phiếu được gắn với người qua số này */
    public function record(
        Organization $organization, User $staff, string $fullName, string $nationalId, array $categories,
        string $proof, CarbonInterface $signedOn, ?CarbonInterface $expiresAt = null,
    ): Consent {
        if (! in_array(DataCategory::NationalId, $categories, true)) {
            throw new DomainException('Phiếu phải đồng ý cho dùng số định danh thì mới ghi nhận được.');
        }
        RealDataGate::assertAllowed(RealDataGate::isSynthetic($nationalId));

        return DB::transaction(function () use ($organization, $staff, $fullName, $nationalId, $categories, $proof, $signedOn, $expiresAt) {
            $fullName = Str::squish($fullName);
            $found    = PersonIdentifier::findPersonByValue($nationalId);
            $person   = $found ? Person::lockForUpdate()->findOrFail($found->id) : Person::create(['full_name' => $fullName]);

            if ($found) {
                $this->assertSamePerson($person, $fullName);
                $this->assertNotOutdated($person, $organization, $signedOn);
            }

            $consent = Consent::grant(
                $person, $organization, ConsentPurpose::LaborStatistics, $categories,
                config('identity.consent_policy_version'), $proof,
                expiresAt: $expiresAt, recordedBy: $staff, grantedAt: $signedOn,
            );
            $found || PersonIdentifier::register($person, $nationalId);

            return $consent;
        });
    }

    private function assertSamePerson(Person $person, string $fullName): void
    {
        if ($person->user_id !== null) {
            throw new DomainException('Người này đã có tài khoản, không ghi nhận bằng phiếu giấy.');
        }
        if (Str::lower(Str::squish($person->full_name)) !== Str::lower($fullName)) {
            throw new DomainException('Số định danh này đã có hồ sơ với họ tên khác. Kiểm tra lại phiếu.');
        }
    }

    /** Phiếu ký trước lần đồng ý hoặc rút lại gần nhất không được làm sống lại phạm vi cũ. */
    private function assertNotOutdated(Person $person, Organization $organization, CarbonInterface $signedOn): void
    {
        $latest = $person->consents()->with('scopes')->where('organization_id', $organization->id)
            ->where('purpose', ConsentPurpose::LaborStatistics)->get()
            ->flatMap(fn (Consent $c) => [$c->granted_at, $c->withdrawn_at, ...$c->scopes->where('is_allowed', false)->pluck('updated_at')])
            ->filter()->max();

        if ($latest && $signedOn->toDateString() < $latest->toDateString()) {
            throw new DomainException("Phiếu ký trước lần thay đổi đồng ý gần nhất ({$latest->format('d/m/Y')}) nên không còn giá trị.");
        }
    }
}

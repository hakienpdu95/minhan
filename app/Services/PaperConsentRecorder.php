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
use App\Support\TwinConsent;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Cán bộ ghi nhận phiếu đồng ý giấy cho người lao động, có hay không có tài khoản; tạo hồ sơ người đó nếu chưa có. */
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
                $this->assertNotOutdated($person, $organization, ConsentPurpose::LaborStatistics, $signedOn);
            }

            $consent = Consent::grant(
                $person, $organization, ConsentPurpose::LaborStatistics, $categories,
                ConsentPurpose::LaborStatistics->policyVersion(), $proof,
                expiresAt: $expiresAt, recordedBy: $staff, grantedAt: $signedOn,
            );
            $found || PersonIdentifier::register($person, $nationalId);

            return $consent;
        });
    }

    /**
     * Phiếu đồng ý Bản sao số, ký riêng. Gắn vào đúng dòng hồ sơ $row, kể cả dòng đã gộp: mỗi dòng giữ dữ liệu phải có đồng ý của chính dòng đó.
     * Người có tài khoản có thể chưa có số định danh trong hệ thống, nên chọn từ thành viên của đơn vị thay vì tra số.
     */
    public function recordTwin(Organization $organization, User $staff, Person $row, string $proof, CarbonInterface $signedOn, ?CarbonInterface $expiresAt = null): Consent
    {
        RealDataGate::assertAllowed(RealDataGate::fromOrigin($row->id, $organization->id));

        return DB::transaction(function () use ($organization, $staff, $row, $proof, $signedOn, $expiresAt) {
            $row = Person::lockForUpdate()->findOrFail($row->id);
            if (! Person::activeIn($organization->id)->whereKey($row->id)->exists()) {
                throw new DomainException('Người này không thuộc đơn vị. Thêm vào đơn vị trước rồi ghi phiếu.');
            }
            $purpose = ConsentPurpose::CompetencyTwin;
            $this->assertNotOutdated($row, $organization, $purpose, $signedOn);

            return Consent::grant($row, $organization, $purpose, $purpose->categories(), $purpose->policyVersion(), $proof, expiresAt: $expiresAt, recordedBy: $staff, grantedAt: $signedOn);
        });
    }

    /**
     * Người có tài khoản tự đồng ý Bản sao số tại một đơn vị mình đang thuộc. Ghi riêng cho từng dòng hồ sơ của chính họ còn thiếu đồng ý:
     * họ chỉ thấy mình là một người, và lúc rút lại cũng rút ở mọi dòng.
     */
    public function recordOwnTwin(Organization $organization, User $user): void
    {
        $personId = $user->person?->id ?? throw new DomainException('Tài khoản chưa gắn với hồ sơ người lao động nào.');

        DB::transaction(function () use ($organization, $user, $personId) {
            $rows = Person::activeIn($organization->id)->whereIn('persons.id', Person::groupOf($personId))->orderBy('id')->lockForUpdate()->get();
            $rows->isNotEmpty() || throw new DomainException('Bạn không thuộc đơn vị này.');
            $purpose = ConsentPurpose::CompetencyTwin;
            foreach ($rows->reject(fn (Person $row) => TwinConsent::allows($row->id, $organization->id)) as $row) {
                RealDataGate::assertAllowed(RealDataGate::fromOrigin($row->id, $organization->id));
                Consent::grant($row, $organization, $purpose, $purpose->categories(), $purpose->policyVersion(), 'Tự đồng ý trên hệ thống, ' . now()->format('H:i d/m/Y'), recordedBy: $user);
            }
        });
    }

    private function assertSamePerson(Person $person, string $fullName): void
    {
        if (Str::lower(Str::squish($person->full_name)) !== Str::lower($fullName)) {
            throw new DomainException('Số định danh này đã có hồ sơ với họ tên khác. Kiểm tra lại phiếu.');
        }
    }

    /** Phiếu ký trước lần đồng ý hoặc rút lại gần nhất không được làm sống lại phạm vi cũ. */
    private function assertNotOutdated(Person $person, Organization $organization, ConsentPurpose $purpose, CarbonInterface $signedOn): void
    {
        $latest = Consent::whereIn('person_id', $person->groupIds())->with('scopes')->where('organization_id', $organization->id)
            ->where('purpose', $purpose)->get()
            ->flatMap(fn (Consent $c) => [$c->granted_at, $c->withdrawn_at, ...$c->scopes->where('is_allowed', false)->pluck('updated_at')])
            ->filter()->max();

        if ($latest && $signedOn->toDateString() < $latest->toDateString()) {
            throw new DomainException("Phiếu ký trước lần thay đổi đồng ý gần nhất ({$latest->format('d/m/Y')}) nên không còn giá trị.");
        }
    }
}

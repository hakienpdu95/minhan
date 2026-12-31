<?php

namespace Tests\Feature;

use App\Models\LaborProfile;
use App\Models\Person;
use App\Models\PersonIdentifier;
use App\Services\PersonMerger;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Evidence\Actions\UploadEvidenceFileAction;
use Modules\Evidence\Actions\VerifyEvidenceAction;
use Modules\Evidence\Data\UploadEvidenceFileData;
use Modules\Evidence\Data\VerifyEvidenceData;
use Modules\Evidence\Models\Evidence;
use Modules\Evidence\Support\EvidenceSubmissionPolicy;
use Modules\Organization\Enums\MemberRole;
use Modules\Organization\Models\Organization;
use Modules\Organization\Models\OrganizationSetting;
use Modules\Organization\Services\MembershipSyncService;
use Tests\BuildsWorkers;
use Tests\TestCase;

/** Sau khi gộp: chính chủ vẫn thấy dữ liệu ở dòng cũ, rút đồng ý và xóa danh tính tính cho cả người; ai được nộp minh chứng thay. */
class MergedPersonAccessTest extends TestCase
{
    use BuildsWorkers, DatabaseTransactions;

    private function upload(Person $owner, ?\App\Models\User $submitter = null): Evidence
    {
        return app(UploadEvidenceFileAction::class)->handle($owner, new UploadEvidenceFileData('Bằng', 'certificate', 'self_declared', []), $submitter);
    }

    private function merge(): array
    {
        $user = $this->account('individual');
        app(MembershipSyncService::class)->join($user, Organization::findOrFail($this->org()->id), MemberRole::Member);
        $old = $user->fresh()->person;
        $this->twinConsent($old);
        $evidence = $this->upload($old);
        \Illuminate\Support\Facades\DB::table('evidence_verifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'evidence_id' => $evidence->id, 'verification_method' => 'manual', 'verification_status' => 'verified', 'created_at' => now(), 'updated_at' => now()]);
        $main = $this->worker('999955550001');
        app(PersonMerger::class)->merge($old, $main, $this->demo('admin'), 'Trùng', 'BB');

        return [$user->fresh(), $old->fresh(), $main->fresh(), $evidence->fresh()];
    }

    public function test_owner_keeps_access_and_can_never_verify_own_evidence(): void
    {
        [$user, $old, $main, $evidence] = $this->merge();
        $this->assertSame([$main->id, $user->id], [$user->person->id, $evidence->submitted_by]);
        $this->actingAs($user);
        $this->get(route('backend.evidences.show', $evidence))->assertOk();
        $this->assertSame(1, $this->get(route('backend.evidences.index'))->assertOk()->viewData('stats')['total']);
        $this->expectExceptionMessage('tự xác minh');
        app(VerifyEvidenceAction::class)->handle($evidence, $main, $user, VerifyEvidenceData::from(['verification_method' => 'manual', 'verification_status' => 'verified', 'transition_reason' => 'T']));
    }

    public function test_only_the_owner_submits_unless_the_organization_allows_staff(): void
    {
        [, , $main] = $this->merge();
        $this->twinConsent($main);
        $staff = $this->account('assessor');
        $this->actingAs($staff);
        try {
            $this->upload($main, $staff);
            $this->fail('Mặc định chỉ chính chủ được nộp');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        $member = $this->account('individual');
        OrganizationSetting::create(['organization_id' => $this->org()->id, 'key' => EvidenceSubmissionPolicy::SETTING, 'value' => EvidenceSubmissionPolicy::STAFF, 'type' => 'string']);
        $evidence = $this->upload($main, $staff->fresh());
        try {
            $this->upload($main, $member); // thành viên thường không nộp thay đồng nghiệp
            $this->fail('Phải từ chối');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }
        $this->assertSame([$main->id, $staff->id], [$evidence->person_id, $evidence->submitted_by]);
        $this->assertFalse($staff->fresh()->can('verify', $evidence)); // người nộp không tự xác minh

        $stranger = $this->worker('999955550002'); // không thuộc tổ chức
        $this->expectException(DomainException::class);
        $this->upload($stranger, $staff->fresh());
    }

    public function test_withdrawal_and_erasure_cover_the_whole_person(): void
    {
        config(['identity.erase_after_withdrawal_days' => 30]);
        [$a, $b] = [$this->worker(null), $this->worker('999955550003')];
        $this->confirmed($this->profile($b, $this->period()));
        app(PersonMerger::class)->merge($a, $b, $this->demo('admin'), 'Trùng', 'BB');
        $a->consents()->sole()->withdraw();
        $this->assertSame(0, Person::whereIn('id', [$a->id, $b->id])->whereHas('consents', fn ($q) => $q->active())->count());
        $this->assertSame(0, LaborProfile::counted(null)->whereIn('person_id', [$a->id, $b->id])->count());

        $b->consents()->sole()->forceFill(['withdrawn_at' => now()->addDays(20)])->save(); // dòng kia rút muộn hơn
        $this->travel(40)->days();
        $this->artisan('identity:erase-withdrawn')->assertSuccessful();
        $this->assertSame('Người Thử', $a->fresh()->full_name);
        $this->travel(20)->days();
        $this->artisan('identity:erase-withdrawn')->assertSuccessful();
        $this->assertNotSame('Người Thử', $a->fresh()->full_name);
        $this->assertNotSame('Người Thử', $b->fresh()->full_name);
        $this->assertNull(PersonIdentifier::findPersonByValue('999955550003'));
    }
}
